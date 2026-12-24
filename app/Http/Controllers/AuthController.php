<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Middleware\LimitStaffSession;
use App\Models\User;
use App\Notifications\Aviso;
use App\Rules\ValidCpf;
use App\Rules\ValidPhone;
use App\Services\Audit;
use App\Services\EmailCode;
use App\Services\Mfa;
use App\Support\Cpf;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const DEVICE = 'lhk_aparelho';

    /** A resposta é igual para e-mail novo ou já cadastrado, para não revelar quem tem conta. */
    public function register(Request $request, EmailCode $codes): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200', 'confirmed', PasswordRule::defaults()],
            // Opcionais: a única confirmação obrigatória é a do e-mail.
            'phone' => ['nullable', 'string', new ValidPhone],
            'cpf' => ['nullable', 'string', new ValidCpf],
        ]);
        $data['email'] = Str::lower($data['email']);
        // Cada cadastro envia um e-mail: sem limite, serviria para encher caixas alheias e esgotar a cota da loja.
        abort_unless(RateLimiter::attempt('cadastro:'.$request->ip(), 20, fn () => true, 3600), 429, 'Muitos cadastros seguidos. Tente de novo em uma hora.');

        $existing = User::where('email', $data['email'])->first();
        $contact = [
            'phone' => isset($data['phone']) ? Phone::normalize($data['phone']) : null,
            'cpf' => isset($data['cpf']) ? Cpf::normalize($data['cpf']) : null,
        ];
        if ($existing && ! $existing->hasVerifiedEmail() && $existing->role === Role::Cliente && $existing->suspended_at === null) {
            // Ninguém provou ser dono deste e-mail ainda: vale o cadastro mais recente, e o código decide.
            $existing->forceFill($request->only('name', 'password') + $contact)->save();
            DB::table('sessions')->where('user_id', $existing->id)->delete();
            $codes->send($existing);
        } elseif ($existing) {
            Hash::make($data['password']);
            RateLimiter::attempt('cadastro-aviso:'.$existing->id, 3, fn () => $existing->notify(new Aviso('Você já tem uma conta',
                'Alguém tentou criar uma conta com este e-mail. Se foi você, entre normalmente ou use "Esqueci minha senha".')), 86400);
        } else {
            $user = new User($request->only('name', 'password') + ['email' => $data['email']]);
            $user->forceFill($contact)->save();
            $codes->send($user);
            Audit::log('conta.criada', $user, userId: $user->id);
        }

        return response()->json(['message' => 'Enviamos um código de 6 dígitos para o seu e-mail.'], 201);
    }

    public function login(Request $request, Mfa $mfa): JsonResponse
    {
        // Sem sessão, a requisição não veio do site autorizado.
        abort_unless($request->hasSession(), 403, 'Origem não permitida.');

        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);
        $email = Str::lower($data['email']);
        $key = 'login:'.hash('sha256', $email.'|'.$request->ip());
        $user = User::where('email', $email)->first();
        // Aparelho que já entrou nesta conta tem contagem própria: erros de estranhos não bloqueiam o dono.
        $device = $request->cookie(self::DEVICE);
        $known = $user !== null && is_string($device) && hash_equals($this->deviceMark($user), $device);
        $accountKey = $known ? 'login-aparelho:'.$user->id : $this->accountKey($email);

        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($accountKey, 30)) {
            Audit::limited('bloqueio:'.$request->ip(), 1, fn () => Audit::log('login.bloqueado', $user, ['conta_informada' => $email], result: 'negado'));
            abort(429, 'Muitas tentativas. Aguarde alguns minutos.');
        }

        // Sempre calcula um hash, para o tempo de resposta não revelar se a conta existe.
        $valid = $user ? Hash::check($data['password'], $user->password) : (Hash::make($data['password']) && false);

        if (! $valid) {
            $this->fail($key, $accountKey, $user, $email);
        }

        if ($user->suspended_at !== null) {
            Audit::log('login.suspenso', $user, result: 'negado');
            abort(403, 'Conta suspensa. Fale com o atendimento.');
        }

        if ($user->hasMfa()) {
            if (blank($data['code'] ?? null)) {
                return response()->json(['mfa_required' => true]);
            }
            if (! $mfa->verify($user, $data['code'])) {
                $this->fail($key, $accountKey, $user, $email, 'mfa.falha', 'code', 'Código inválido.');
            }
        }

        RateLimiter::clear($key);
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $data['password']])->save();
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();
        $request->session()->put(LimitStaffSession::KEY, now()->unix());
        Audit::log('login.sucesso', $user);

        return response()->json(['user' => $this->profile($user)])->withCookie(cookie(self::DEVICE, $this->deviceMark($user), 60 * 24 * 180));
    }

    public function logout(Request $request): JsonResponse
    {
        Audit::log('logout', $request->user());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Você saiu da conta.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    /** Público: a pessoa confirma logo após o cadastro. O erro é o mesmo para conta inexistente. */
    public function confirmEmail(Request $request, EmailCode $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'], 'code' => ['required', 'digits:6'],
            'password' => ['nullable', 'string', 'max:200', PasswordRule::defaults()],
        ]);
        $user = User::where('email', Str::lower($data['email']))->first();
        // Quem confirma precisa ser quem criou a senha: já entrou com ela ou a envia agora.
        $signedIn = $user !== null && Auth::guard('web')->id() === $user->id;
        if (! $signedIn && blank($data['password'] ?? null)) {
            throw ValidationException::withMessages(['code' => 'Entre com seu e-mail e senha para confirmar a conta.']);
        }

        if (! $user || $user->hasVerifiedEmail() || ! $codes->confirm($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Código inválido ou vencido. Confira ou peça outro.']);
        }
        if (! $signedIn && ! Hash::check($data['password'], $user->password)) {
            // Outra pessoa cadastrou este e-mail por último. O dono da caixa de entrada decide: vale a senha dele, e os dados alheios saem.
            $user->forceFill(['password' => $data['password'], 'phone' => null, 'cpf' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        Audit::log('email.confirmado', $user, userId: $user->id);

        return response()->json(['message' => 'E-mail confirmado. Sua conta está liberada.']);
    }

    public function resendCode(Request $request, EmailCode $codes): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);
        if ($user = User::where('email', Str::lower($data['email']))->first()) {
            $codes->send($user);
        }

        return response()->json(['message' => 'Se a conta ainda não foi confirmada, enviamos um novo código. Use sempre o mais recente.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);
        $email = Str::lower($data['email']);
        $key = 'senha-link:'.hash('sha256', $email);
        // A resposta é a mesma quando passa do limite, para não revelar nada.
        if (! RateLimiter::tooManyAttempts($key, 5) && Password::sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT) {
            RateLimiter::hit($key, 3600);
            Audit::log('senha.recuperacao', User::where('email', $email)->first(), result: 'pendente');
        }

        return response()->json(['message' => 'Se o e-mail estiver cadastrado, você receberá um link para criar uma nova senha.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            // Quem provou ser dono do e-mail não fica preso ao bloqueio causado por outra pessoa.
            RateLimiter::clear($this->accountKey($user->email));
            $user->notify(new Aviso('Sua senha foi alterada', 'A senha da sua conta foi alterada e todas as sessões foram encerradas. Se não foi você, fale conosco imediatamente.'));
            Audit::log('senha.redefinida', $user, userId: $user->id);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Link inválido ou vencido. Peça um novo.']);
        }

        return response()->json(['message' => 'Senha alterada. Entre com a nova senha.']);
    }

    private function accountKey(string $email): string
    {
        return 'login-conta:'.hash('sha256', $email);
    }

    /** Inclui a senha: ao trocá-la, os aparelhos antigos deixam de ser conhecidos. O cookie só alivia o bloqueio, não dá acesso. */
    private function deviceMark(User $user): string
    {
        return hash_hmac('sha256', 'aparelho|'.$user->id.'|'.$user->password, (string) config('app.key'));
    }

    private function fail(string $key, string $accountKey, ?User $user, string $email, string $action = 'login.falha', string $field = 'email', string $message = 'E-mail ou senha incorretos.'): never
    {
        RateLimiter::hit($key, 300);
        RateLimiter::hit($accountKey, 900);
        // O dono da conta é o afetado, não o responsável: não há prova de que foi ele.
        Audit::log($action, $user, ['conta_informada' => $email], result: 'negado');

        throw ValidationException::withMessages([$field => $message]);
    }

    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'mfa' => $user->hasMfa(),
            'role' => $user->role->value,
            'permissions' => $user->role->permissions(),
        ];
    }
}
