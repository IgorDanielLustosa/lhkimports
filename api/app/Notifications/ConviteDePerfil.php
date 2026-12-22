<?php

namespace App\Notifications;

use App\Enums\Role;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** Enviada pela tarefa EnviarConvite, que só registra o envio depois que o servidor de e-mail aceita. */
class ConviteDePerfil extends Notification
{
    public function __construct(#[SensitiveParameter] public string $token, public Role $from, public Role $to) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Após o "#", o token não chega a servidores nem a históricos de acesso.
        return (new MailMessage)->subject('Confirmação de alteração de perfil da sua conta')
            ->greeting('Olá, '.$notifiable->name.'.')
            ->line('Foi solicitada uma alteração no perfil da sua conta em nossa plataforma.')
            ->line('Perfil atual: **'.$this->from->label().'**')
            ->line('Novo perfil: **'.$this->to->label().'**')
            ->line('Para confirmar essa alteração e ativar seu novo acesso, clique no botão abaixo:')
            ->action('CONFIRMAR ALTERAÇÃO', config('app.frontend_url').'/ativar-acesso#token='.$this->token)
            ->line('Após confirmar, você precisará verificar seu endereço de e-mail e configurar ou validar a autenticação multifator (MFA). Essas etapas são necessárias para garantir a segurança da sua conta.')
            ->line('O link vale por 48 horas e só funciona uma vez.')
            ->line('Caso não reconheça essa solicitação, não clique no link e entre em contato com o administrador da plataforma.')
            ->salutation('Equipe LHK Imports');
    }
}
