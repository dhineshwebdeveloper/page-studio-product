<?php

use App\Enums\PageStatus;
use App\Enums\Role;
use App\Jobs\UpdateSearchResults;
use App\Livewire\Search\Index;
use App\Models\GoogleConnection;
use App\Models\Page;
use App\Models\PageType;
use App\Search\SearchResults;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function onlinePage(string $slug, array $more = []): Page
{
    $type = PageType::first() ?? makeType(auth()->user());
    $page = new Page(['page_type_id' => $type->id, 'values' => [], 'problems' => [], 'title' => ucfirst($slug), 'url_path' => "/$slug/"]);
    $page->forceFill($more + ['status' => PageStatus::Live, 'live_revision' => 1, 'live_url' => "https://www.example.com/$slug/", 'published_at' => now()->subDays(60)])->save();

    return $page->fresh();
}

function fakeGoogle(array $sites = ['sc-domain:example.com']): void
{
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
        '*/searchAnalytics/query' => fn ($r) => Http::response(['rows' => count($r['dimensions']) === 1
            ? [['keys' => ['https://www.example.com/leeds'], 'clicks' => 1, 'impressions' => 400, 'position' => 4.26], ['keys' => ['https://www.example.com/other'], 'clicks' => 9, 'impressions' => 90, 'position' => 1]]
            : [['keys' => ['https://www.example.com/leeds/', 'boiler <b>leeds'], 'clicks' => 1, 'impressions' => 300, 'position' => 4]]]),
        '*/webmasters/v3/sites' => Http::response(['siteEntry' => array_map(fn ($s) => ['siteUrl' => $s, 'permissionLevel' => 'siteFullUser'], $sites)]),
        '*/runPagespeed*' => fn ($r) => str_contains($r->url(), 'not-an-address') ? Http::response(['error' => ['message' => 'Invalid url']], 400)
            : Http::response(['lighthouseResult' => ['categories' => ['performance' => ['score' => 0.41]], 'audits' => ['largest-contentful-paint' => ['displayValue' => "5.1\u{a0}s"]]]]),
    ]);
}

it('connects Search Console and brings the numbers to the right pages', function () {
    actAs(owner());
    fakeGoogle();
    $leeds = onlinePage('leeds');
    $york = onlinePage('york');
    Livewire::test(Index::class)->set('keyFile', 'nonsense')->call('connect')->assertHasErrors('keyFile')
        ->set('keyFile', keyFile())->call('connect')->assertHasNoErrors()
        ->assertSee('few open it')->assertSee('has not shown this page')->assertSee('boiler <b>leeds');

    expect($leeds->fresh())->clicks->toBe(1)->impressions->toBe(400)->position->toEqual(4.3)
        ->and($york->fresh())->impressions->toBe(0)->position->toBeNull()
        ->and(GoogleConnection::first()->property)->toBe('sc-domain:example.com')
        ->and(DB::table('google_connections')->value('private_key'))->not->toContain('PRIVATE KEY');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sites/sc-domain%3Aexample.com/searchAnalytics'));
});

it('explains what to do when the account sees no property', function () {
    actAs(owner());
    fakeGoogle([]);
    Livewire::test(Index::class)->set('keyFile', keyFile())->call('connect')->assertHasErrors('property')->assertSee('robot@example.iam.gserviceaccount.com');
    Livewire::test(Index::class)->call('setProperty', 'sc-domain:someone-else.com')->assertStatus(422);
});

it('shows why Google refused', function () {
    actAs(owner());
    Http::fake(['*' => Http::response(['error' => 'invalid_grant', 'error_description' => 'account not found'], 400)]);
    Livewire::test(Index::class)->set('keyFile', keyFile())->call('connect')->assertHasErrors('keyFile')->assertSee('account not found');
    $g = new GoogleConnection(['client_email' => 'a@b.co', 'private_key' => json_decode(keyFile(), true)['private_key'], 'property' => 'sc-domain:x.com']);
    $g->save();
    UpdateSearchResults::dispatchSync($g->workspace_id);
    expect($g->fresh()->last_error)->toContain('refused');
});

it('measures speed with a checked key', function () {
    actAs(owner());
    $page = onlinePage('leeds');
    Http::fake(['*' => Http::response(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 400)]);
    Livewire::test(Index::class)->set('speedKey', 'wrong-key-1234567890123')->call('saveSpeedKey')->assertHasErrors('speedKey');
    Http::swap(new Factory);
    fakeGoogle();
    Livewire::test(Index::class)->set('speedKey', 'right-key-1234567890123')->call('saveSpeedKey')->assertHasNoErrors()->call('checkSpeed')->assertSee('Slow on phones')->assertSee('5.1 s');
    expect($page->fresh())->speed_score->toBe(41)->and(DB::table('google_connections')->value('speed_key'))->not->toContain('right-key');
});

it('keeps keys to the owner and admins, and numbers inside the workspace', function () {
    $owner = actAs(owner());
    onlinePage('leeds');
    $editor = member($owner->currentWorkspace, Role::Editor);
    $viewer = member($owner->currentWorkspace, Role::Viewer);
    actAs($editor);
    foreach (['connect', 'saveSpeedKey', 'disconnect', 'refreshProperties'] as $action) {
        Livewire::test(Index::class)->call($action)->assertForbidden();
    }
    actAs($viewer);
    Livewire::test(Index::class)->assertSee('Leeds')->call('checkSpeed')->assertForbidden();
    actAs(owner('Other'));
    Livewire::test(Index::class)->assertDontSee('Leeds');
    $this->get('/google')->assertOk();
});

it('sees one address however it is written', function () {
    expect(SearchResults::key('https://WWW.example.com/a%20b/'))->toBe(SearchResults::key('http://www.example.com/a b'));
});
