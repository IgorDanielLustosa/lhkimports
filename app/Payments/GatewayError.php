<?php

namespace App\Payments;

use App\Services\Audit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/** Erro do provedor em forma que pode ser guardada: sem token, cabeçalhos ou corpo do pedido. */
readonly class GatewayError
{
    private function __construct(
        public string $code,
        public string $message,
        /** O provedor recebeu e disse não. Falso quando o resultado é desconhecido. */
        public bool $refused,
    ) {}

    public static function from(Throwable $error): self
    {
        if ($error instanceof ConnectionException) {
            return new self('sem_resposta', 'O gateway não respondeu.', false);
        }
        if (! $error instanceof RequestException) {
            return new self(mb_substr(class_basename($error), 0, 60), 'Erro interno ao falar com o gateway.', false);
        }

        $status = $error->response->status();
        $body = $error->response->json();
        $body = is_array($body) ? $body : [];
        $cause = is_array($body['cause'] ?? null) ? ($body['cause'][0] ?? $body['cause']) : [];
        $code = is_array($cause) && is_scalar($cause['code'] ?? null) ? $cause['code'] : ($body['error'] ?? null);
        $message = is_array($cause) && is_string($cause['description'] ?? null) ? $cause['description'] : ($body['message'] ?? null);

        return new self(
            mb_substr($status.(is_scalar($code) && $code !== '' ? ':'.$code : ''), 0, 60),
            Audit::cleanText(is_string($message) && $message !== '' ? $message : 'O gateway respondeu com o código '.$status.'.'),
            in_array($status, [400, 404, 422], true),
        );
    }

    public function toArray(): array
    {
        return ['codigo' => $this->code, 'mensagem' => $this->message];
    }
}
