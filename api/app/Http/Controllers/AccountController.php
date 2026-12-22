<?php

namespace App\Http\Controllers;

use App\Enums\ProfileChangeStatus;
use App\Enums\Role;
use App\Models\ContactConfirmation;
use App\Notifications\Aviso;
use App\Rules\ValidPhone;
use App\Services\Audit;
use App\Services\Mfa;
use App\Services\ProfileChanges;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function confirmPassword(Request $request): JsonResponse
    {
        $this->checkPassword($request);
        $request->session()->passwordConfirmed();

        return response()->json(['message' => 'Senha confirmada.']);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $this->checkPassword($request);
        $data = $request->validate(['new_password' => ['required', 'string', 'max:200', 'confirmed', Password::defaults()]]);
        $user = $request->user();
        $user->forceFill(['password' => $data['new_password']])->save();
        $this->endOtherSessions($request);
        $user->notify(new Aviso('Sua senha foi alterada', 'A senha da sua conta foi alterada. Se não foi você, redefina a senha e fale conosco.'));
        Audit::log('senha.alterada', $user);

        return response()->json(['message' => 'Senha alterada. As outras sessões foram encerradas.']);
    }

    public function sessions(Request $request): JsonResponse
    {
        $sessions = DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get();

        return response()->json(['data' => $sessions->map(fn ($session) => [
            'device' => mb_substr((string) $session->user_agent, 0, 120),
            'ip' => $session->ip_address,
            'last_activity' => date(DATE_ATOM, $session->last_activity),
            'current' => $session->id === $request->session()->getId(),
        ])]);
    }

    public function destroyOtherSessions(Request $request): JsonResponse
    {
        $this->endOtherSessions($request);

        return response()->json(['message' => 'As outras sessões foram encerradas.']);
    }

    public function startMfa(Request $request, Mfa $mfa, ProfileChanges $changes): JsonResponse
    {
        $user = $request->user();
        // Cliente confirma só o e-mail; as duas etapas são da equipe e de quem está ativando um convite.
        abort_unless($user->isStaff() || $changes->pendingFor($user)?->status === ProfileChangeStatus::PendingMfaSetup, 403, 'A verificação em duas etapas é só para a equipe da loja.');
        abort_if($user->hasMfa(), 409, 'A verificação em duas etapas já está ativa.');
        $user->forceFill(['mfa_secret' => $mfa->newSecret(), 'mfa_last_step' => null])->save();

        return response()->json(['secret' => $user->mfa_secret, 'uri' => $mfa->uri($user)]);
    }

    public function confirmMfa(Request $request, Mfa $mfa): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        abort_if($user->hasMfa(), 409, 'A verificação em duas etapas já está ativa.');

        if (! $mfa->verify($user, $data['code'])) {
            Audit::log('mfa.falha', $user, ['etapa' => 'conta'], result: 'negado');
            throw ValidationException::withMessages(['code' => 'Código inválido.']);
        }

        $codes = $mfa->enable($user->refresh());
        $this->endOtherSessions($request);

        return response()->json(['recovery_codes' => $codes]);
    }

    /** Troca os códigos de recuperação; os anteriores deixam de valer. */
    public function renewRecoveryCodes(Request $request, Mfa $mfa): JsonResponse
    {
        $this->checkPassword($request);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        abort_unless($user->hasMfa(), 409, 'Ative a verificação em duas etapas primeiro.');

        if (! $mfa->verify($user, $data['code'])) {
            Audit::log('mfa.falha', $user, ['etapa' => 'conta'], result: 'negado');
            throw ValidationException::withMessages(['code' => 'Código inválido.']);
        }
        $codes = $mfa->newRecoveryCodes($user->refresh());
        Audit::log('mfa.codigos_renovados', $user);

        return response()->json(['recovery_codes' => $codes]);
    }

    /** Exige senha e código: uma sessão roubada não basta para desligar a proteção. */
    public function disableMfa(Request $request, Mfa $mfa): JsonResponse
    {
        $this->checkPassword($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user();

        if (! $mfa->verify($user, $data['code'])) {
            Audit::log('mfa.falha', $user, ['etapa' => 'conta'], result: 'negado');
            throw ValidationException::withMessages(['code' => 'Código inválido.']);
        }

        $user->refresh()->forceFill(['mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_confirmed_at' => null, 'mfa_last_step' => null])->save();
        $user->notify(new Aviso('Verificação em duas etapas desativada', 'A proteção extra da sua conta foi desligada. Se não foi você, troque a senha agora.'));
        Audit::log('mfa.desativado', $user);

        return response()->json(['message' => 'Verificação em duas etapas desativada.']);
    }

    public function addresses(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->addresses()->latest('id')->get()]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        abort_if($request->user()->addresses()->count() >= 20, 422, 'Limite de endereços atingido.');
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', new ValidPhone],
            'zip' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'street' => ['required', 'string', 'max:120'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:80'],
            'district' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', 'in:AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO'],
        ]);
        $data['zip'] = str_replace('-', '', $data['zip']);
        $data['phone'] = Phone::normalize($data['phone']);

        return response()->json(['data' => $request->user()->addresses()->create($data)], 201);
    }

    public function destroyAddress(Request $request, int $id): JsonResponse
    {
        $request->user()->addresses()->findOrFail($id)->delete();

        return response()->json(['message' => 'Endereço removido.']);
    }

    /** Apaga os dados da conta. Pedidos são mantidos pelo prazo legal, ligados a uma conta anônima. */
    public function destroy(Request $request, ProfileChanges $changes): JsonResponse
    {
        $this->checkPassword($request);
        $user = $request->user();
        abort_if($user->role !== Role::Cliente, 403, 'Contas da equipe são encerradas pelo proprietário.');
        abort_if($user->orders()->whereNotIn('status', ['entregue', 'cancelado', 'reembolsado'])->exists(), 422,
            'Você tem pedidos em andamento. Conclua-os antes de excluir a conta.');

        // A auditoria guarda quem era a pessoa antes de os dados serem apagados.
        $snapshot = ['nome' => $user->name, 'email' => $user->email];
        DB::transaction(function () use ($user, $changes, $snapshot) {
            Audit::log('conta.excluida', $user, before: $snapshot);
            $changes->cancelOpenFor($user);
            $user->addresses()->delete();
            ContactConfirmation::where('user_id', $user->id)->delete();
            $user->cartItems()->delete();
            $user->favorites()->detach();
            $user->forceFill([
                'name' => 'Conta excluída', 'email' => 'excluida-'.$user->id.'@invalid', 'password' => Str::random(64),
                'email_verified_at' => null, 'suspended_at' => now(), 'mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_confirmed_at' => null,
                'phone' => null, 'phone_verified_at' => null, 'phone_verified_via' => null, 'cpf' => null,
            ])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return response()->json(['message' => 'Sua conta foi excluída.']);
    }

    private function checkPassword(Request $request): void
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'Senha incorreta.']);
        }
    }

    private function endOtherSessions(Request $request): void
    {
        $count = DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        if ($count > 0) {
            Audit::log('sessoes.revogadas', $request->user(), ['quantidade' => $count]);
        }
    }
}
