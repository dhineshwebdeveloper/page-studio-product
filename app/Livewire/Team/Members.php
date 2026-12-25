<?php

namespace App\Livewire\Team;

use App\Actions\Team\InviteMember;
use App\Enums\Role;
use App\Livewire\Concerns\LimitsUse;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\Mailing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Team')]
class Members extends Component
{
    use LimitsUse;

    public string $email = '';

    public string $role = 'editor';

    /** The link of the invite just made, to send it another way. Shown once: only its fingerprint is kept. */
    public string $link = '';

    public function invite(InviteMember $inviter): void
    {
        $this->authorize('team.manage');
        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, Role::assignable()))],
        ]);

        if ($this->tooOften('invite', 30, 3600) || $this->tooOften('invite-to', 4, 86400, mb_strtolower(trim($this->email)))) {
            return;
        }
        $this->link = route('invitations.show', $inviter->handle($this->workspace(), auth()->user(), $this->email, Role::from($this->role))->plainToken);
        $this->reset('email');
        $this->role = 'editor';
        $this->dispatch('notify', message: Mailing::isOff() ? 'Invite made. Send the link yourself.' : 'Invite sent.');
    }

    public function changeRole(int $userId, string $role): void
    {
        $this->authorize('team.manage');
        $member = $this->member($userId);
        $new = Role::tryFrom($role);
        abort_if(! $new || ! in_array($new, Role::assignable(), true), 422);
        abort_if($this->roleOf($member) === Role::Owner || $member->id === auth()->id(), 403);

        $this->workspace()->members()->updateExistingPivot($member->id, ['role' => $new->value]);
        ActivityLog::record('team.role_changed', "Changed {$member->name} to {$new->label()}", ['user_id' => $member->id, 'role' => $new->value]);
        $this->dispatch('notify', message: "{$member->name} is now {$new->label()}.");
    }

    /** Hand the company over. The old owner stays as an admin. */
    public function makeOwner(int $userId): void
    {
        $this->authorize('workspace.delete');
        $member = $this->member($userId);
        abort_if($member->id === auth()->id(), 403);

        DB::transaction(function () use ($member) {
            $this->workspace()->members()->updateExistingPivot(auth()->id(), ['role' => Role::Admin->value]);
            $this->workspace()->members()->updateExistingPivot($member->id, ['role' => Role::Owner->value]);
            $this->workspace()->forceFill(['owner_id' => $member->id])->save();
        });
        ActivityLog::record('team.owner_changed', "Made {$member->name} the owner", ['user_id' => $member->id]);
        $this->redirectRoute('team');
    }

    public function removeMember(int $userId): void
    {
        $this->authorize('team.manage');
        $member = $this->member($userId);
        abort_if($this->roleOf($member) === Role::Owner || $member->id === auth()->id(), 403);

        $this->workspace()->members()->detach($member->id);
        if ($member->current_workspace_id === $this->workspace()->id) {
            $member->forceFill(['current_workspace_id' => null])->save();
        }
        ActivityLog::record('team.removed', "Removed {$member->name} from the team", ['user_id' => $member->id]);
        $this->dispatch('notify', message: "{$member->name} was removed.");
    }

    public function leave()
    {
        $user = auth()->user();
        abort_if($this->roleOf($user) === Role::Owner, 403);

        ActivityLog::record('team.left', "{$user->name} left the team");
        $this->workspace()->members()->detach($user->id);
        $user->forceFill(['current_workspace_id' => null])->save();

        return $this->redirectRoute('dashboard');
    }

    public function resendInvite(int $inviteId, InviteMember $inviter): void
    {
        $this->authorize('team.manage');
        $invite = $this->workspace()->invitations()->findOrFail($inviteId);
        if ($this->tooOften('invite', 30, 3600) || $this->tooOften('invite-to', 4, 86400, $invite->email)) {
            return;
        }
        $this->link = route('invitations.show', $inviter->handle($this->workspace(), auth()->user(), $invite->email, $invite->role)->plainToken);
        $this->dispatch('notify', message: Mailing::isOff() ? "A new link for {$invite->email} was made. Send it yourself." : "A new invite was sent to {$invite->email}.");
    }

    public function revokeInvite(int $inviteId): void
    {
        $this->authorize('team.manage');
        $invite = $this->workspace()->invitations()->findOrFail($inviteId);
        $invite->delete();
        ActivityLog::record('team.invite_revoked', "Cancelled the invite for {$invite->email}");
        $this->dispatch('notify', message: 'Invite cancelled.');
    }

    public function render()
    {
        $workspace = $this->workspace();

        return view('livewire.team.members', [
            'members' => $workspace->members()->orderBy('name')->get(),
            'invites' => $workspace->invitations()->with('inviter')->latest()->get(),
            'roles' => Role::assignable(),
            'canManage' => auth()->user()->can('team.manage'),
        ]);
    }

    private function workspace()
    {
        return app(CurrentWorkspace::class)->require();
    }

    private function member(int $userId): User
    {
        return $this->workspace()->members()->whereKey($userId)->firstOrFail();
    }

    private function roleOf(User $user): ?Role
    {
        $pivot = $this->workspace()->members()->whereKey($user->id)->first()?->pivot;

        return $pivot ? Role::from($pivot->role) : null;
    }
}
