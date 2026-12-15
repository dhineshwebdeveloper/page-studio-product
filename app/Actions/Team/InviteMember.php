<?php

namespace App\Actions\Team;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvite;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class InviteMember
{
    /** Invite (or re-invite) an email address. A repeat invite gets a new link and 7 more days. */
    public function handle(Workspace $workspace, User $by, string $email, Role $role): WorkspaceInvitation
    {
        $email = mb_strtolower(trim($email));

        if ($role === Role::Owner) {
            throw ValidationException::withMessages(['email' => 'A workspace has one owner. Invite as admin instead.']);
        }
        if ($workspace->members()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already in the team.']);
        }

        $invite = $workspace->invitations()->firstOrNew(['email' => $email]);
        $isNew = ! $invite->exists;
        $invite->role = $role;
        $invite->invited_by = $by->id;
        $token = $invite->refreshToken();
        $invite->save();

        Notification::route('mail', $email)->notify(new WorkspaceInvite($invite, $token));

        ActivityLog::record($isNew ? 'team.invited' : 'team.reinvited', ($isNew ? 'Invited ' : 'Sent a new invite to ')."{$email} as {$role->label()}", ['email' => $email, 'role' => $role->value], $workspace, $by);

        return $invite;
    }
}
