<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvite extends Notification
{
    public function __construct(public WorkspaceInvitation $invite, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $workspace = $this->invite->workspace;
        $by = $this->invite->inviter?->name ?? 'A team member';

        return (new MailMessage)
            ->subject("{$by} invited you to {$workspace->name} on ".config('app.name'))
            ->greeting('You have been invited')
            ->line("{$by} invited you to join **{$workspace->name}** as **{$this->invite->role->label()}**.")
            ->action('Accept invite', route('invitations.show', $this->token))
            ->line('This link works for '.WorkspaceInvitation::DAYS_VALID.' days. If you did not expect it, you can ignore this email.');
    }
}
