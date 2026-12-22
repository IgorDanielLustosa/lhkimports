<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PedidoAtualizado extends Aviso
{
    public function __construct(public string $orderId, string $subject, string $text)
    {
        parent::__construct($subject, $text);
    }

    public function toMail(): MailMessage
    {
        return parent::toMail()->action('Ver pedido', config('app.frontend_url').'/conta/pedidos/'.$this->orderId);
    }
}
