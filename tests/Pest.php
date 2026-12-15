<?php

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** A verified user who owns a new workspace. */
function owner(string $company = 'Northwind Roofing'): User
{
    $user = User::factory()->create();
    Workspace::createFor($user, $company);

    return $user->fresh();
}

/** A verified user added to $workspace with $role. */
function member(Workspace $workspace, Role $role): User
{
    $user = User::factory()->create();
    $workspace->members()->attach($user->id, ['role' => $role->value]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();

    return $user->fresh();
}
