<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RedefinirSenha extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Após o "#", o token não chega a servidores nem a históricos de acesso.
        $url = config('app.frontend_url').'/redefinir-senha#'.http_build_query(['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)->subject('Redefinição de senha')->greeting($notifiable->greeting())
            ->line('Recebemos um pedido para redefinir sua senha.')
            ->action('Criar nova senha', $url)
            ->line('O link vale por 60 minutos e só funciona uma vez. Se não foi você, ignore esta mensagem.')
            ->salutation('Equipe LHK Imports');
    }
}
