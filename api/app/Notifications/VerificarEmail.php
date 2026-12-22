<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class VerificarEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)->subject('Confirme seu e-mail')->greeting('Olá!')
            ->line('Confirme seu e-mail para comprar e vender na LHK Imports.')
            ->action('Confirmar e-mail', $url)
            ->line('O link vale por 60 minutos. Se você não criou uma conta, ignore esta mensagem.')
            ->salutation('Equipe LHK Imports');
    }
}
