<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Endereço pelo CEP, no ViaCEP. A consulta sai do servidor: o ViaCEP recebe só o CEP. */
class Cep
{
    private const STATES = '/^[A-Z]{2}$/';

    /** @return array{street: string, district: string, city: string, state: string}|null nulo quando o CEP não existe */
    public function find(string $cep): ?array
    {
        $key = 'cep:'.$cep;
        $saved = Cache::get($key);
        if ($saved === null) {
            $saved = $this->fetch($cep);
            Cache::put($key, $saved, $saved === [] ? now()->addHours(6) : now()->addDays(30));
        }

        return $saved ?: null;
    }

    private function fetch(string $cep): array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(5)->withoutRedirecting()->get("https://viacep.com.br/ws/{$cep}/json/");
        } catch (ConnectionException) {
            $response = null;
        }
        $data = $response?->successful() ? $response->json() : null;
        abort_unless(is_array($data), 503, 'A busca de CEP não respondeu. Preencha o endereço à mão.');
        if (isset($data['erro']) || ! preg_match(self::STATES, (string) ($data['uf'] ?? ''))) {
            return [];
        }
        $text = fn (string $field, int $size) => mb_substr(trim((string) ($data[$field] ?? '')), 0, $size);

        return ['street' => $text('logradouro', 120), 'district' => $text('bairro', 80), 'city' => $text('localidade', 80), 'state' => $data['uf']];
    }
}
