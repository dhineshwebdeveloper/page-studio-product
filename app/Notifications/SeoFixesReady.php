<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** After the weekly check: there is something to approve. */
class SeoFixesReady extends Notification
{
    use Queueable;

    public function __construct(private string $company, private int $good, private int $pages) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("SEO fixes for {$this->company} wait for you")
            ->line("The weekly check of your website is done: {$this->good} of {$this->pages} pages have no errors or warnings.")
            ->line('The AI is writing fixes for the others. Nothing changes on your website until you approve it.')
            ->action('Look at the fixes', route('seo'));
    }
}
