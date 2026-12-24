<?php

namespace App\Support;

use SensitiveParameter;

class Cpf
{
    /** Confere os dois dígitos verificadores. Não prova que o CPF existe nem de quem é. */
    public static function normalize(#[SensitiveParameter] string $value): ?string
    {
        if (! preg_match('/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/', $value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (preg_match('/^(\d)\1{10}$/', $digits)) {
            return null;
        }
        foreach ([9, 10] as $size) {
            $sum = 0;
            for ($i = 0; $i < $size; $i++) {
                $sum += (int) $digits[$i] * ($size + 1 - $i);
            }
            if ((int) $digits[$size] !== ($sum * 10) % 11 % 10) {
                return null;
            }
        }

        return $digits;
    }

    /** Permite comparar sem guardar o número. Usa a chave do servidor, porque os CPFs possíveis são poucos. */
    public static function digest(#[SensitiveParameter] string $digits): string
    {
        return hash_hmac('sha256', 'cpf|'.$digits, (string) config('app.key'));
    }

    public static function mask(#[SensitiveParameter] string $digits): string
    {
        return '***.***.*'.substr($digits, 7, 2).'-'.substr($digits, 9);
    }
}
