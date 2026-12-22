<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PedidoAtualizado extends Aviso
{
    public function __construct(public string $orderId, string $subject, string $text)
    {
        parent::__construct($subject, $text);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return parent::toMail($notifiable)->action('Ver pedido', config('app.frontend_url').'/pedido/'.$this->orderId);
    }
}
