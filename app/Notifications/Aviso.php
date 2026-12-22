<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class Aviso extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $subject, public string $text) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->greeting($notifiable->greeting())->line($this->text)->salutation('Equipe LHK Imports');
    }
}
