<?php

namespace App\Payments;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Chaves do Mercado Pago: as cadastradas no painel ou, na falta delas, as do .env. */
class MercadoPagoCredentials
{
    private const NAME = 'mercadopago';

    /** @return array{token: string, webhook_secret: string, test: ?bool, updated_at: ?string} */
    public function current(): array
    {
        $setting = Setting::find(self::NAME);

        return [
            'token' => (string) ($setting->value['token'] ?? config('loja.mercadopago.token')),
            'webhook_secret' => (string) ($setting->value['webhook_secret'] ?? config('loja.mercadopago.webhook_secret')),
            'test' => $setting->value['test'] ?? null,
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
    }

    public function complete(): bool
    {
        $current = $this->current();

        return filled($current['token']) && filled($current['webhook_secret']);
    }

    /** Confere o token no Mercado Pago antes de guardar. Devolve se a conta é de teste. */
    public function save(#[SensitiveParameter] string $token, #[SensitiveParameter] string $webhookSecret): bool
    {
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->get('https://api.mercadopago.com/users/me');
        } catch (ConnectionException) {
            abort(503, 'O Mercado Pago não respondeu. Nada foi alterado. Tente de novo em alguns minutos.');
        }
        if (in_array($response->status(), [400, 401, 403], true)) {
            throw ValidationException::withMessages(['token' => 'O Mercado Pago não reconheceu este Access Token.']);
        }
        abort_unless($response->successful(), 503, 'O Mercado Pago não respondeu. Nada foi alterado. Tente de novo em alguns minutos.');
        if ($response->json('site_id') !== 'MLB') {
            throw ValidationException::withMessages(['token' => 'Use uma conta do Mercado Pago do Brasil.']);
        }

        $test = str_starts_with($token, 'TEST-') || in_array('test_user', (array) $response->json('tags'), true);
        Setting::updateOrCreate(['name' => self::NAME], ['value' => ['token' => $token, 'webhook_secret' => $webhookSecret, 'test' => $test]]);

        return $test;
    }
}
