<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the old address, so that nobody loses an account without hearing of it. */
class EmailChanged extends Notification
{
    public function __construct(public string $new) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$name, $domain] = explode('@', $this->new) + [1 => ''];

        return (new MailMessage)
            ->subject('The email address of your '.config('app.name').' account was changed')
            ->greeting('Your email address was changed')
            ->line('Your account now uses '.mb_substr($name, 0, 1)."***@$domain.")
            ->line('If this was you, there is nothing to do. If not, answer this email at once.');
    }
}
