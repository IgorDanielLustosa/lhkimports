<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** Não vai para a fila: quem está se cadastrando espera o código na tela. */
class CodigoEmail extends Notification
{
    public function __construct(#[SensitiveParameter] public string $code, public bool $novoPerfil = false) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->novoPerfil ? 'Código para ativar seu novo perfil' : 'Seu código de confirmação da LHK Imports')->greeting($notifiable->greeting())
            ->line($this->novoPerfil ? 'Use este código na página de ativação para confirmar seu e-mail:' : 'Use este código para confirmar seu e-mail e liberar sua conta:')
            ->line('**'.$this->code.'**')
            ->line('Ele vale por 15 minutos e só funciona uma vez. Não passe este código a ninguém: a LHK Imports nunca pede.')
            ->line($this->novoPerfil ? 'Se não foi você, troque sua senha e fale com o administrador.' : 'Se você não criou uma conta, ignore esta mensagem.')
            ->salutation('Equipe LHK Imports');
    }
}
