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

    public function send(User $user): void
    {
        if ($user->hasVerifiedEmail() || $user->suspended_at !== null) {
            return;
        }
        if ($code = $this->create($user, 'email')) {
            // Enviado depois da resposta, para o tempo dela não revelar se a conta existe.
            defer(fn () => $user->notifyNow(new CodigoEmail($code)));
        }
    }

    public function confirm(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->check($user, 'email', $code) && $user->markEmailAsVerified();
    }

    /** Código para outra finalidade, como ativar um perfil. Falso quando passou do limite; erro de envio é lançado. */
    public function issue(User $user, string $purpose): bool
    {
        if (! $code = $this->create($user, $purpose)) {
            return false;
        }
        $user->notifyNow(new CodigoEmail($code, novoPerfil: true));

        return true;
    }

    public function check(User $user, string $purpose, #[SensitiveParameter] string $code): bool
    {
        // A tentativa é contada antes da conferência: pedidos simultâneos não ganham chances extras.
        if (RateLimiter::hit($this->tries($user, $purpose), self::MINUTES * 60) > 5) {
            Cache::forget($this->key($user, $purpose));

            return false;
        }
        $expected = Cache::get($this->key($user, $purpose));

        return is_string($expected) && hash_equals($expected, $this->digest($user, $purpose, $code))
            // Só um pedido consegue retirar o código: ele vale uma única vez.
            && Cache::lock($this->key($user, $purpose).':uso', 10)->get(fn () => Cache::pull($this->key($user, $purpose)) === $expected) === true;
    }

    /** Limita o envio por conta: impede encher a caixa de alguém e renovar tentativas sem fim. */
    private function create(User $user, string $purpose): ?string
    {
        if (! RateLimiter::attempt('codigo-envio:'.$purpose.':'.$user->id, 5, fn () => true, 3600)) {
            return null;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($user, $purpose), $this->digest($user, $purpose, $code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->tries($user, $purpose));

        return $code;
    }

    private function key(User $user, string $purpose): string
    {
        return 'codigo:'.$purpose.':'.$user->id;
    }

    private function tries(User $user, string $purpose): string
    {
        return 'codigo-tentativa:'.$purpose.':'.$user->id;
    }

    /** Inclui o e-mail: se ele mudar, o código antigo deixa de valer. */
    private function digest(User $user, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $purpose.'|'.$user->id.'|'.$user->email.'|'.$code, (string) config('app.key'));
    }
}
