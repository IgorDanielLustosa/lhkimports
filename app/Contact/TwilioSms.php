<?php

namespace App\Contact;

use SensitiveParameter;

class TwilioSms extends PhoneProvider
{
    public static function label(): string
    {
        return 'Twilio';
    }

    public static function fields(): array
    {
        return [
            'account_sid' => ['label' => 'Account SID', 'hint' => 'Começa com AC.', 'secret' => false, 'pattern' => '/^AC[0-9a-f]{32}$/i'],
            'auth_token' => ['label' => 'Auth Token', 'hint' => 'Aparece na página inicial da Twilio.', 'secret' => true, 'pattern' => '/^[A-Za-z0-9]{32,100}$/'],
            'from' => ['label' => 'Número de envio', 'hint' => 'Com + e o código do país, como +15005550006.', 'secret' => false, 'pattern' => '/^\+[1-9]\d{7,14}$/'],
        ];
    }

    public function send(string $phone, #[SensitiveParameter] string $code, int $minutes): void
    {
        $sid = $this->credentials['account_sid'];
        $this->call(fn ($http) => $http->asForm()->withBasicAuth($sid, $this->credentials['auth_token'])
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => $this->credentials['from'],
                'To' => '+'.$phone,
                'Body' => $this->text($code, $minutes),
            ]));
    }
}
