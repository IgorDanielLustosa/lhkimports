<?php

namespace App\Contact;

use SensitiveParameter;

/** API oficial do WhatsApp (Cloud API). Exige um modelo de autenticação em português aprovado pela Meta. */
class MetaWhatsApp extends PhoneProvider
{
    private const VERSION = 'v26.0';

    public static function label(): string
    {
        return 'WhatsApp oficial (Meta)';
    }

    public static function fields(): array
    {
        return [
            'token' => ['label' => 'Token de acesso permanente', 'hint' => 'De um usuário do sistema, no Gerenciador de Negócios da Meta.', 'secret' => true, 'pattern' => '/^[A-Za-z0-9_\-|.]{20,500}$/'],
            'phone_number_id' => ['label' => 'Identificação do número', 'hint' => 'É o Phone number ID, não o telefone.', 'secret' => false, 'pattern' => '/^\d{5,30}$/'],
            'template' => ['label' => 'Nome do modelo', 'hint' => 'Modelo de autenticação com botão de copiar código, em português do Brasil.', 'secret' => false, 'pattern' => '/^[a-z0-9_]{1,100}$/'],
        ];
    }

    public function send(string $phone, #[SensitiveParameter] string $code, int $minutes): void
    {
        $parameter = [['type' => 'text', 'text' => $code]];
        $this->call(fn ($http) => $http->withToken($this->credentials['token'])
            ->post('https://graph.facebook.com/'.self::VERSION.'/'.$this->credentials['phone_number_id'].'/messages', [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => $this->credentials['template'],
                    'language' => ['code' => 'pt_BR'],
                    'components' => [
                        ['type' => 'body', 'parameters' => $parameter],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $parameter],
                    ],
                ],
            ]));
    }
}
