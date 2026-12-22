<?php

namespace App\Support;

/** Telefones do Brasil, guardados como "(61) 99999-9999". */
class Phone
{
    private const AREAS = '1[1-9]|2[12478]|3[1-578]|4[1-9]|5[1345]|6[1-9]|7[134579]|8[1-9]|9[1-9]';

    /** Confere só o formato: DDD existente e celular com 9 dígitos ou fixo com 8. */
    public static function normalize(string $value): ?string
    {
        if (! preg_match('/^[0-9()+\-\s]{10,20}$/', $value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (! preg_match('/^('.self::AREAS.')(9\d{8}|[2-5]\d{7})$/', $digits, $part)) {
            return null;
        }

        return '('.$part[1].') '.substr($part[2], 0, -4).'-'.substr($part[2], -4);
    }

    /** Código por mensagem só chega a celular. */
    public static function isMobile(string $phone): bool
    {
        return strlen(preg_replace('/\D/', '', $phone)) === 11;
    }

    /** Formato internacional sem o sinal de mais: 5561999999999. */
    public static function international(string $phone): string
    {
        return '55'.preg_replace('/\D/', '', $phone);
    }
}
