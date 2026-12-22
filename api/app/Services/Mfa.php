<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class Mfa
{
    public function __construct(private Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    public function uri(User $user): string
    {
        return $this->totp->getQRCodeUrl('LHK Imports', $user->email, $user->mfa_secret);
    }

    /** Aceita um código do aplicativo ou um código de recuperação; ambos valem uma única vez. */
    public function verify(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = User::lockForUpdate()->findOrFail($user->id);

            if (preg_match('/^\d{6}$/', $code)) {
                $step = $locked->mfa_secret
                    ? $this->totp->verifyKeyNewer($locked->mfa_secret, $code, $locked->mfa_last_step ?? 0, 1)
                    : false;
                if ($step === false) {
                    return false;
                }
                $locked->forceFill(['mfa_last_step' => $step])->save();

                return true;
            }

            $hash = hash('sha256', Str::upper(trim($code)));
            $codes = $locked->mfa_recovery_codes ?? [];
            if (! in_array($hash, $codes, true)) {
                return false;
            }
            $locked->forceFill(['mfa_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();

            return true;
        });
    }

    /**
     * Liga a proteção depois que o primeiro código foi conferido.
     *
     * @return list<string>
     */
    public function enable(User $user): array
    {
        $user->forceFill(['mfa_confirmed_at' => now()])->save();
        Audit::log('mfa.ativado', $user);

        return $this->newRecoveryCodes($user);
    }

    /** @return list<string> Códigos em texto, mostrados uma única vez. */
    public function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => Str::upper(bin2hex(random_bytes(5))), range(1, 8));
        $user->forceFill(['mfa_recovery_codes' => array_map(fn ($code) => hash('sha256', $code), $codes)])->save();

        return $codes;
    }
}
