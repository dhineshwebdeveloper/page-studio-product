<?php

use App\Data\RowData;
use App\Enums\PageStatus;
use App\Enums\Role;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Site;
use App\Models\User;
use App\Models\Workspace;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\Starters;
use App\Support\CurrentWorkspace;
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

function actAs(User $user): User
{
    test()->actingAs($user);
    app(CurrentWorkspace::class)->set($user->currentWorkspace, $user->roleIn($user->currentWorkspace));

    return $user;
}

function makeType(User $owner, string $starter = 'service_city'): PageType
{
    return app(CurrentWorkspace::class)->run($owner->currentWorkspace, function () use ($starter) {
        $t = new PageType(PageTypeSchema::normalize(Starters::get($starter)));
        $t->save();

        return $t;
    });
}

function approvedPage(string $city = 'Leeds'): Page
{
    $type = auth()->user()->currentWorkspace->id && PageType::first() ? PageType::first() : makeType(auth()->user());
    $values = ['service' => 'Boiler repair', 'city' => $city, 'local_facts' => ['Hard water']];
    $page = new Page(['page_type_id' => $type->id, 'values' => $values, 'problems' => []] + RowData::identity($type->definition(), $values, 'Co'));
    $page->forceFill(['status' => PageStatus::Approved, 'revision' => 1, 'issues' => [], 'content' => [
        'meta_title' => 'Meta & title', 'meta_description' => 'Description', 'sections' => ['intro' => "One <b>\n\nTwo", 'process' => ['First'], 'faqs' => [['q' => 'Q?', 'a' => 'A.']]],
    ]])->save();

    return $page->fresh();
}

require_once __DIR__.'/FakeWeb.php';

function site(string $kind = 'wordpress'): Site
{
    return Site::create(['name' => 'example.com', 'kind' => $kind, 'url' => 'https://example.com', 'username' => 'ann', 'secret' => 'top-secret', 'is_default' => true]);
}

/** The content of a service account file, with a real key made for this run. */
function keyFile(): string
{
    static $pem;
    if (! $pem) {
        $conf = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => $conf]);
        openssl_pkey_export($key, $pem, null, ['config' => $conf]);
        unlink($conf);
    }

    return json_encode(['type' => 'service_account', 'client_email' => 'robot@example.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://evil.example.com/token']);
}
