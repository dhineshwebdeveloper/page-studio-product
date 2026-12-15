<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\Starters;
use App\Support\CurrentWorkspace;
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

        app(CurrentWorkspace::class)->run($ws, function () use ($daniel) {
            $solar = Starters::get('service_city');
            $solar['name'] = 'Solar installation in a town';
            $solar['description'] = 'Home solar panels and batteries, one page per town we cover.';
            $solar['status'] = 'active';
            $solar['url_pattern'] = '/solar-panels/{city}/';
            $solar['fields'][0]['example'] = 'Solar panel installation';
            $solar['fields'][1]['example'] = 'Exeter';
            $solar['fields'][2]['example'] = 'Exeter, Topsham, Exmouth, Crediton';
            $solar['fields'][3]['example'] = "Many Exeter homes have south-facing slate roofs\nParts of the city centre are conservation areas where panels need planning consent";
            $solar['fields'][4]['example'] = "MCS certified installers\nEvery quote includes a roof survey and shading check";
            $solar['fields'][5]['example'] = 'usually 4 to 6 weeks from survey to switch-on';
            $solar['seo']['keyword_pattern'] = 'solar panels {city}';
            $solar['writing']['about'] = 'Coastal Solar Ltd fits solar panels and home batteries across Devon and Cornwall.';
            $solar['rules']['banned_words'] = ['free electricity', 'pays for itself'];

            $product = Starters::get('product_industry');
            $product['name'] = 'Battery for a business type';

            foreach ([$solar, $product] as $data) {
                $t = new PageType(PageTypeSchema::normalize($data));
                $t->created_by = $t->updated_by = $daniel->id;
                $t->save();
            }
        });
        ActivityLog::record('page_type.created', 'Created the page type Solar installation in a town', [], $ws, $daniel);

        $second = Workspace::createFor($priya, 'Harbour Kitchens', 'Europe/London');
        ActivityLog::record('workspace.created', 'Created the workspace Harbour Kitchens', [], $second, $priya);
        $priya->forceFill(['current_workspace_id' => $ws->id])->save();
    }
}
