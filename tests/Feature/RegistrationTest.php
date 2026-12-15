<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\CurrentWorkspace;

it('shows the sign up screen', function () {
    $this->get('/register')->assertOk()->assertSee('Create your account');
});

it('creates the user and their company workspace as owner', function () {
    $this->post('/register', [
        'name' => 'Priya Raman',
        'company' => 'Coastal Solar Ltd',
        'email' => 'priya@coastalsolar.example',
        'password' => 'long-enough-pass',
        'password_confirmation' => 'long-enough-pass',
        'terms' => '1',
    ])->assertRedirect('/dashboard');

    $user = User::where('email', 'priya@coastalsolar.example')->firstOrFail();
    $ws = $user->currentWorkspace;

    expect($ws->name)->toBe('Coastal Solar Ltd')
        ->and($ws->owner_id)->toBe($user->id)
        ->and($user->roleIn($ws)->value)->toBe('owner');

    app(CurrentWorkspace::class)->set($ws);
    expect(ActivityLog::where('action', 'workspace.created')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('needs a company name and accepted terms', function () {
    $this->post('/register', [
        'name' => 'No Company',
        'email' => 'x@example.com',
        'password' => 'long-enough-pass',
        'password_confirmation' => 'long-enough-pass',
    ])->assertSessionHasErrors(['company', 'terms']);

    expect(User::count())->toBe(0);
});

it('asks new users to verify their email before the dashboard', function () {
    $user = User::factory()->unverified()->create();
    \App\Models\Workspace::createFor($user, 'Unverified Co');

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/email/verify');
});
