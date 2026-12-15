<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local demo data only (php artisan db:seed --class=DemoSeeder). Sample people and companies, not real customers.
 * Sign in: priya@coastalsolar.example / demo-password-1
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $make = fn (string $name, string $email) => User::forceCreate([
            'name' => $name, 'email' => $email, 'password' => Hash::make('demo-password-1'), 'email_verified_at' => now(),
        ]);

        $priya = $make('Priya Raman', 'priya@coastalsolar.example');
        $daniel = $make('Daniel Okafor', 'daniel@coastalsolar.example');
        $mei = $make('Mei Lin', 'mei@coastalsolar.example');
        $tomas = $make('Tomás Ruiz', 'tomas@coastalsolar.example');

        $ws = Workspace::createFor($priya, 'Coastal Solar Ltd', 'Europe/London');
        $ws->members()->attach($daniel->id, ['role' => Role::Admin->value]);
        $ws->members()->attach($mei->id, ['role' => Role::Editor->value]);
        $ws->members()->attach($tomas->id, ['role' => Role::Viewer->value]);

        $invite = $ws->invitations()->make(['email' => 'sara.k@coastalsolar.example', 'role' => Role::Editor]);
        $invite->invited_by = $daniel->id;
        $invite->refreshToken();
        $invite->save();

        foreach ([
            [$priya, 'workspace.created', 'Created the workspace Coastal Solar Ltd', 6],
            [$priya, 'team.invited', 'Invited daniel@coastalsolar.example as Admin', 6],
            [$daniel, 'team.joined', 'Daniel Okafor joined as Admin', 5],
            [$daniel, 'team.invited', 'Invited mei@coastalsolar.example as Editor', 5],
            [$mei, 'team.joined', 'Mei Lin joined as Editor', 4],
            [$daniel, 'team.invited', 'Invited tomas@coastalsolar.example as Viewer', 3],
            [$tomas, 'team.joined', 'Tomás Ruiz joined as Viewer', 2],
            [$daniel, 'team.invited', 'Invited sara.k@coastalsolar.example as Editor', 1],
        ] as [$by, $action, $text, $daysAgo]) {
            $log = ActivityLog::record($action, $text, [], $ws, $by);
            $log->forceFill(['created_at' => now()->subDays($daysAgo)->setTime(9 + $daysAgo, 14)])->save();
        }

        $second = Workspace::createFor($priya, 'Harbour Kitchens', 'Europe/London');
        ActivityLog::record('workspace.created', 'Created the workspace Harbour Kitchens', [], $second, $priya);
        $priya->forceFill(['current_workspace_id' => $ws->id])->save();
    }
}
