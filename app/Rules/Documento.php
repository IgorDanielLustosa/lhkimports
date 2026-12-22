<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CPF ou CNPJ numérico com dígitos verificadores corretos. */
class Documento implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        $weights = match (strlen($digits)) {
            11 => [11, 10, 9, 8, 7, 6, 5, 4, 3, 2],
            14 => [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
            default => null,
        };

        if ($weights === null || preg_match('/^(\d)\1+$/', $digits) || ! $this->matches($digits, $weights)) {
            $fail('Informe um CPF ou CNPJ válido.');
        }
    }

    private function matches(string $digits, array $weights): bool
    {
        $length = strlen($digits);

        foreach ([$length - 2, $length - 1] as $position) {
            $used = array_slice($weights, count($weights) - $position);
            $sum = 0;
            foreach ($used as $i => $weight) {
                $sum += (int) $digits[$i] * $weight;
            }
            $check = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            if ((int) $digits[$position] !== $check) {
                return false;
            }
        }

        return true;
    }
}
