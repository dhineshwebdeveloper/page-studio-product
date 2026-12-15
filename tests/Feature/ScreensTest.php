<?php

use App\Enums\Role;
use App\Livewire\Workspace\Settings;
use App\Models\User;
use Livewire\Livewire;

it('renders every screen for a signed-in owner', function (string $url, string $text) {
    $this->actingAs(owner('Harbour Kitchens'))->get($url)->assertOk()->assertSee($text);
})->with([
    ['/dashboard', 'Set up Harbour Kitchens'],
    ['/team', 'Invite someone'],
    ['/activity', 'Nothing has happened in this workspace yet.'],
    ['/settings/workspace', 'Delete workspace'],
    ['/settings/workspace', 'Created '],
    ['/profile', '2-step sign in'],
]);

it('shows the sign in screens to guests and sends them away from the app', function () {
    $this->get('/login')->assertOk()->assertSee('Sign in');
    $this->get('/forgot-password')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
});

it('sends a user without a workspace to create one', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/dashboard')->assertRedirect('/workspaces/create');
    $this->actingAs($user)->get('/workspaces/create')->assertOk()->assertSee('not in any workspace');
});

it('falls back to another workspace when the current one was left', function () {
    $user = owner('First');
    $second = owner('Second')->currentWorkspace;
    $second->members()->attach($user->id, ['role' => 'editor']);
    $user->forceFill(['current_workspace_id' => $second->id])->save();
    $second->members()->detach($user->id);

    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Set up First');
});

it('lets only the owner delete a workspace, after typing its name', function () {
    $owner = owner('Delete Me Co');
    $ws = $owner->currentWorkspace;
    $admin = member($ws, Role::Admin);

    $this->actingAs($admin);
    app(\App\Support\CurrentWorkspace::class)->set($ws, Role::Admin);
    Livewire::test(Settings::class)->set('confirmName', 'Delete Me Co')->call('deleteWorkspace')->assertForbidden();

    $this->actingAs($owner);
    app(\App\Support\CurrentWorkspace::class)->set($ws, Role::Owner);
    Livewire::test(Settings::class)->set('confirmName', 'wrong')->call('deleteWorkspace')->assertHasErrors('confirmName');
    Livewire::test(Settings::class)->set('confirmName', 'Delete Me Co')->call('deleteWorkspace')->assertRedirect(route('dashboard'));

    expect($ws->fresh()->trashed())->toBeTrue()->and($owner->fresh()->current_workspace_id)->toBeNull();
});

it('lets a viewer read settings but not save them', function () {
    $ws = owner()->currentWorkspace;
    $viewer = member($ws, Role::Viewer);
    $this->actingAs($viewer);
    app(\App\Support\CurrentWorkspace::class)->set($ws, Role::Viewer);

    Livewire::test(Settings::class)->set('name', 'Hacked')->call('save')->assertForbidden();
    expect($ws->fresh()->name)->not->toBe('Hacked');
});

it('renders every screen for a user in several workspaces (strict loading)', function (string $url) {
    $user = owner('Main Co');
    \App\Models\Workspace::createFor($user, 'Second Co');
    $user->forceFill(['current_workspace_id' => $user->workspaces()->where('name', 'Main Co')->first()->id])->save();

    $this->actingAs($user->fresh())->get($url)->assertOk()->assertSee('Main Co');
})->with(['/dashboard', '/team', '/activity', '/settings/workspace', '/profile']);
