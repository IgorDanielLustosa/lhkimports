<?php

namespace App\Contact;

use SensitiveParameter;

class ZenviaSms extends PhoneProvider
{
    public static function label(): string
    {
        return 'Zenvia';
    }

    public static function fields(): array
    {
        return [
            'token' => ['label' => 'Token da API', 'hint' => 'Criado no painel da Zenvia, em API.', 'secret' => true, 'pattern' => '/^[A-Za-z0-9_\-.]{16,300}$/'],
            'from' => ['label' => 'Remetente', 'hint' => 'Identificador do remetente cadastrado na Zenvia.', 'secret' => false, 'pattern' => '/^[A-Za-z0-9_\-.]{2,60}$/'],
        ];
    }

    public function send(string $phone, #[SensitiveParameter] string $code, int $minutes): void
    {
        $this->call(fn ($http) => $http->withHeaders(['X-API-TOKEN' => $this->credentials['token']])
            ->post('https://api.zenvia.com/v2/channels/sms/messages', [
                'from' => $this->credentials['from'],
                'to' => $phone,
                'contents' => [['type' => 'text', 'text' => $this->text($code, $minutes)]],
            ]));
    }
}
