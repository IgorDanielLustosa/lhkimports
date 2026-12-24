<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Aviso;
use App\Payments\MercadoPagoCredentials;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** As chaves entram por aqui e nunca saem: a tela só recebe o final do token. */
class PaymentSettingsController extends Controller
{
    public function __construct(private MercadoPagoCredentials $credentials) {}

    public function show(): JsonResponse
    {
        $current = $this->credentials->current();

        return response()->json(['data' => [
            'configured' => $this->credentials->complete(),
            'token_end' => filled($current['token']) ? mb_substr($current['token'], -4) : null,
            'has_secret' => filled($current['webhook_secret']),
            'test' => $current['test'],
            'updated_at' => $current['updated_at'],
            'webhook_url' => config('app.url').'/v1/webhooks/mercadopago',
        ]]);
    }

    /** Quem troca estas chaves escolhe para onde vai o dinheiro: pede senha recente e código, e avisa os responsáveis. */
    public function update(Request $request, Mfa $mfa): JsonResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:300', 'regex:/^(APP_USR|TEST)-[A-Za-z0-9_-]+$/'],
            'webhook_secret' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{16,200}$/'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Digite o código do aplicativo autenticador.',
            'token.regex' => 'O Access Token começa com APP_USR- ou TEST-. Confira se copiou inteiro.',
            'webhook_secret.regex' => 'A assinatura secreta parece incompleta. Copie de novo no Mercado Pago.',
        ]);
        $current = $this->credentials->current();
        // Campo vazio mantém a chave que já está guardada.
        $token = ($data['token'] ?? null) ?: $current['token'];
        $secret = ($data['webhook_secret'] ?? null) ?: $current['webhook_secret'];
        foreach (['token' => [$token, 'Informe o Access Token.'], 'webhook_secret' => [$secret, 'Informe a assinatura secreta.']] as $field => [$value, $message]) {
            if (blank($value)) {
                throw ValidationException::withMessages([$field => $message]);
            }
        }

        $user = $request->user();
        abort_if(RateLimiter::hit('pagamentos-mfa:'.$user->id, 900) > 5, 429, 'Muitas tentativas. Aguarde 15 minutos.');
        if (! $mfa->verify($user, $data['code'])) {
            Audit::log('mfa.falha', $user, ['etapa' => 'chaves de pagamento'], result: 'negado');
            throw ValidationException::withMessages(['code' => 'Código inválido ou já usado. Espere o próximo código do aplicativo.']);
        }

        $test = $this->credentials->save($token, $secret);
        RateLimiter::clear('pagamentos-mfa:'.$user->id);
        $end = fn (string $value) => $value === '' ? null : mb_substr($value, -4);
        Audit::log('pagamentos.configurar', null, ['conta_de_teste' => $test, 'assinatura_trocada' => $secret !== $current['webhook_secret']],
            before: ['final_da_chave' => $end($current['token'])], after: ['final_da_chave' => $end($token)]);

        User::whereIn('role', [Role::Master, Role::Proprietario])->whereNull('suspended_at')->get()->each->notify(new Aviso('Chaves do Mercado Pago alteradas',
            'As chaves que definem a conta que recebe as vendas foram trocadas por '.$user->plainName().'. Se você não reconhece essa mudança, suspenda a conta dessa pessoa e confira as chaves agora.'));

        return $this->show();
    }
}
