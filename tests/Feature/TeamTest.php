<?php

use App\Enums\Role;
use App\Livewire\Team\Members;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvite;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** Sets the workspace context the way the middleware does for a Livewire test. */
function asMember(User $user)
{
    test()->actingAs($user);
    app(\App\Support\CurrentWorkspace::class)->set($user->currentWorkspace, $user->roleIn($user->currentWorkspace));

    return $user;
}

it('lets an owner invite someone and emails a link', function () {
    Notification::fake();
    $owner = asMember(owner());

    Livewire::test(Members::class)->set('email', 'Sam@Example.com')->set('role', 'editor')->call('invite')->assertHasNoErrors();

    $invite = WorkspaceInvitation::firstOrFail();
    expect($invite->email)->toBe('sam@example.com')->and($invite->role)->toBe(Role::Editor)
        ->and(strlen($invite->token_hash))->toBe(64);
    Notification::assertSentTo(new AnonymousNotifiable, WorkspaceInvite::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'sam@example.com');
});

it('does not allow inviting an owner or an existing member', function () {
    Notification::fake();
    $owner = asMember(owner());
    $existing = member($owner->currentWorkspace, Role::Editor);
    $owner->forceFill(['current_workspace_id' => $owner->currentWorkspace->id])->save();

    Livewire::test(Members::class)->set('email', 'x@example.com')->set('role', 'owner')->call('invite')->assertHasErrors('role');
    Livewire::test(Members::class)->set('email', $existing->email)->set('role', 'viewer')->call('invite')->assertHasErrors('email');
});

it('blocks editors and viewers from managing the team', function (Role $role) {
    $ws = owner()->currentWorkspace;
    asMember(member($ws, $role));

    Livewire::test(Members::class)->set('email', 'y@example.com')->call('invite')->assertForbidden();
})->with([Role::Editor, Role::Viewer]);

it('lets everyone in the workspace see the team page', function () {
    $ws = owner()->currentWorkspace;
    $viewer = member($ws, Role::Viewer);

    $this->actingAs($viewer)->get('/team')->assertOk()->assertSee('Members');
});

it('lets an admin change roles but never the owner\'s', function () {
    $owner = owner();
    $ws = $owner->currentWorkspace;
    $admin = member($ws, Role::Admin);
    $editor = member($ws, Role::Editor);
    asMember($admin);

    Livewire::test(Members::class)->call('changeRole', $editor->id, 'viewer');
    expect($editor->roleIn($ws))->toBe(Role::Viewer);

    Livewire::test(Members::class)->call('changeRole', $owner->id, 'viewer')->assertForbidden();
    expect($owner->roleIn($ws))->toBe(Role::Owner);
});

it('removes a member and lets a member leave', function () {
    $owner = owner();
    $ws = $owner->currentWorkspace;
    $editor = member($ws, Role::Editor);
    $viewer = member($ws, Role::Viewer);

    asMember($owner);
    Livewire::test(Members::class)->call('removeMember', $editor->id);
    expect($ws->hasMember($editor))->toBeFalse();

    asMember($viewer);
    Livewire::test(Members::class)->call('leave')->assertRedirect(route('dashboard'));
    expect($ws->hasMember($viewer))->toBeFalse();
});

it('does not let the owner leave or be removed', function () {
    $owner = owner();
    $admin = member($owner->currentWorkspace, Role::Admin);

    asMember($owner);
    Livewire::test(Members::class)->call('leave')->assertForbidden();

    asMember($admin);
    Livewire::test(Members::class)->call('removeMember', $owner->id)->assertForbidden();
});

describe('invite links', function () {
    function makeInvite(string $email = 'new@example.com', Role $role = Role::Editor): array
    {
        Notification::fake();
        $owner = owner('Inviting Co');
        $invite = $owner->currentWorkspace->invitations()->make(['email' => $email, 'role' => $role]);
        $invite->invited_by = $owner->id;
        $token = $invite->refreshToken();
        $invite->save();

        return [$owner, $invite, $token];
    }

    it('lets a new person sign up from the link and join with the invited role', function () {
        [$owner, $invite, $token] = makeInvite();

        $this->get("/invitations/{$token}")->assertOk()->assertSee('Join Inviting Co');
        $this->get('/register')->assertSee('Join Inviting Co')->assertDontSee('Company name');

        $this->post('/register', [
            'name' => 'New Person', 'email' => 'new@example.com',
            'password' => 'long-enough-pass', 'password_confirmation' => 'long-enough-pass', 'terms' => '1',
        ])->assertRedirect("/invitations/{$token}");

        $this->get("/invitations/{$token}")->assertRedirect('/dashboard');

        $user = User::where('email', 'new@example.com')->first();
        expect($user->roleIn($owner->currentWorkspace))->toBe(Role::Editor)
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->workspaces()->count())->toBe(1)
            ->and(WorkspaceInvitation::count())->toBe(0);
    });

    it('lets an existing user accept while signed in', function () {
        [$owner, $invite, $token] = makeInvite('pat@example.com', Role::Viewer);
        $pat = owner('Pat Own Co');
        $pat->forceFill(['email' => 'pat@example.com'])->save();

        $this->actingAs($pat)->get("/invitations/{$token}")->assertRedirect('/dashboard');
        expect($pat->fresh()->current_workspace_id)->toBe($owner->current_workspace_id)
            ->and($pat->workspaces()->count())->toBe(2);
    });

    it('refuses a signed-in user with another email', function () {
        [, , $token] = makeInvite('right@example.com');
        $this->actingAs(owner())->get("/invitations/{$token}")->assertForbidden()->assertSee('another email');
    });

    it('refuses expired and unknown links', function () {
        [, $invite, $token] = makeInvite();
        $invite->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->get("/invitations/{$token}")->assertStatus(410)->assertSee('expired');
        $this->get('/invitations/not-a-real-token')->assertStatus(410)->assertSee('does not work');
    });
});
