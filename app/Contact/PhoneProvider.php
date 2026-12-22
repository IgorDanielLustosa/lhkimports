<?php

namespace App\Contact;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/** Serviço que entrega o código. Para incluir outro, crie a classe e registre em ContactSettings::CHANNELS. */
abstract class PhoneProvider
{
    /** @param array<string, string> $credentials */
    public function __construct(#[SensitiveParameter] protected array $credentials) {}

    abstract public static function label(): string;

    /**
     * Campos do painel. O nome de campo secreto nunca volta para a tela com valor.
     *
     * @return array<string, array{label: string, hint: string, secret: bool, pattern: string}>
     */
    abstract public static function fields(): array;

    /**
     * @param  string  $phone  no formato 5561999999999
     *
     * @throws DeliveryFailed
     */
    abstract public function send(string $phone, #[SensitiveParameter] string $code, int $minutes): void;

    /** Sem acentos: com eles o SMS cabe menos texto e pode ser cobrado em dobro. */
    protected function text(#[SensitiveParameter] string $code, int $minutes): string
    {
        return "LHK Imports: {$code} e o seu codigo. Vale por {$minutes} minutos. Nao passe para ninguem.";
    }

    /** @param callable(PendingRequest): Response $call */
    protected function call(callable $call): void
    {
        try {
            // Não repete sozinho: a primeira tentativa pode ter sido entregue e cobrada.
            $response = $call(Http::acceptJson()->connectTimeout(4)->timeout(10)->withoutRedirecting());
        } catch (ConnectionException) {
            throw new DeliveryFailed('sem_resposta');
        }
        if (! $response->successful()) {
            throw new DeliveryFailed('http_'.$response->status());
        }
    }
}
