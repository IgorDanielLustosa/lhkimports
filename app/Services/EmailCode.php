<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\CodigoEmail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/** Código de 6 dígitos que confirma o e-mail. Só o resumo dele fica guardado. */
class EmailCode
{
    private const MINUTES = 15;

    /** Limita o envio por conta: impede encher a caixa de alguém e renovar tentativas sem fim. */
    public function send(User $user): void
    {
        if ($user->hasVerifiedEmail() || $user->suspended_at !== null || ! RateLimiter::attempt('codigo-envio:'.$user->id, 5, fn () => true, 3600)) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($user), $this->digest($user, $code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear('codigo-tentativa:'.$user->id);
        // Enviado depois da resposta, para o tempo dela não revelar se a conta existe.
        defer(fn () => $user->notifyNow(new CodigoEmail($code)));
    }

    public function confirm(User $user, #[SensitiveParameter] string $code): bool
    {
        // A tentativa é contada antes da conferência: pedidos simultâneos não ganham chances extras.
        if (RateLimiter::hit('codigo-tentativa:'.$user->id, self::MINUTES * 60) > 5) {
            Cache::forget($this->key($user));

            return false;
        }
        $expected = Cache::get($this->key($user));
        if (! is_string($expected) || ! hash_equals($expected, $this->digest($user, $code))) {
            return false;
        }
        Cache::forget($this->key($user));

        return $user->markEmailAsVerified();
    }

    private function key(User $user): string
    {
        return 'codigo-email:'.$user->id;
    }

    /** Inclui o e-mail: se ele mudar, o código antigo deixa de valer. */
    private function digest(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$code, (string) config('app.key'));
    }
}
