<?php

use App\Enums\PageStatus;
use App\Livewire\Pages\Show;
use App\Livewire\Sites\Index;
use App\Models\Page;
use App\Models\Site;
use App\Publishing\PublishException;
use App\Publishing\PublishQueue;
use App\Publishing\Shopify;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function webflowSite(): Site
{
    return Site::create(['name' => 'Acme, Places', 'kind' => 'webflow', 'url' => 'https://acme.com/places', 'secret' => 'tok', 'is_default' => true,
        'settings' => ['collection' => 's1/c1', 'body' => 'text', 'title' => 'meta-title', 'description' => null]]);
}

function shopifySite(string $secret = 'shpat_x'): Site
{
    return Site::create(['name' => 'Acme', 'kind' => 'shopify', 'url' => 'https://acme.myshopify.com', 'username' => 'id', 'secret' => $secret, 'is_default' => true, 'settings' => ['domain' => 'https://acme.com']]);
}

it('connects a Webflow collection and finds its fields', function () {
    actAs(owner());
    $field = fn ($slug, $type, $required = false) => ['slug' => $slug, 'type' => $type, 'isRequired' => $required, 'isEditable' => true, 'displayName' => ucfirst($slug)];
    $fields = [$field('name', 'PlainText', true), $field('slug', 'PlainText', true), $field('text', 'RichText'), $field('meta-title', 'PlainText'), $field('photo', 'Image', true)];
    Http::fake([
        '*/v2/sites' => Http::response(['sites' => [['id' => 's1', 'displayName' => 'Acme', 'shortName' => 'acme', 'customDomains' => []]]]),
        '*/v2/sites/s1/collections' => Http::response(['collections' => [['id' => 'c1', 'displayName' => 'Places']]]),
        '*/v2/collections/c1' => function () use (&$fields) {
            return Http::response(['displayName' => 'Places', 'slug' => 'places', 'fields' => $fields]);
        },
    ]);
    $form = Livewire::test(Index::class)->set('kind', 'webflow')->set('password', 'tok')->call('connect')->assertHasErrors('collection')->assertSee('Acme, Places');
    $form->set('collection', 's1/c1')->call('connect')->assertHasErrors('url')->assertSee('cannot fill them: Photo');
    array_pop($fields);
    $form->call('connect')->assertHasNoErrors();
    expect(Site::sole())->url->toBe('https://acme.webflow.io/places')->settings->toMatchArray(['body' => 'text', 'title' => 'meta-title', 'description' => null]);
    // Connecting it again keeps one entry.
    Livewire::test(Index::class)->set('kind', 'webflow')->set('password', 'tok2')->set('collection', 's1/c1')->call('connect')->assertHasNoErrors();
    expect(Site::sole()->secret)->toBe('tok2');
});

it('refuses a Webflow collection that the token does not reach', function () {
    actAs(owner());
    Http::fake(['*/v2/sites' => Http::response(['sites' => []])]);
    Livewire::test(Index::class)->set('kind', 'webflow')->set('password', 'tok')->set('collection', 'x/../../evil')->call('connect')->assertHasErrors('collection');
    Http::assertSentCount(1);
});

it('publishes to Webflow, updates, and takes offline', function () {
    actAs(owner());
    webflowSite();
    Http::fakeSequence()->push(['items' => []])->push(['id' => 'i1'], 202) // nothing there yet: create
        ->push(['id' => 'i1'])                            // update
        ->push(['message' => 'not live'], 409)->push(['id' => 'i1'])->push(['publishedItemIds' => ['i1']], 202) // was offline
        ->push('', 404)->push(['items' => []])->push(['id' => 'i2'], 202)        // deleted there
        ->push('', 204);
    $page = approvedPage();
    $go = function () use ($page) {
        Page::whereKey($page->id)->update(['status' => PageStatus::Approved]);
        PublishQueue::add($page->fresh());

        return $page->fresh();
    };
    expect($go())->status->toBe(PageStatus::Live)->remote_id->toBe('i1')->live_url->toBe('https://acme.com/places/boiler-repair-in-leeds');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['isDraft'] === false && $r['fieldData']['slug'] === 'boiler-repair-in-leeds' && $r['fieldData']['meta-title'] === 'Meta & title' && str_contains($r['fieldData']['text'], '<p>One &lt;b&gt;</p>') && count($r['fieldData']) === 4);
    expect($go()->remote_id)->toBe('i1')->and($go()->remote_id)->toBe('i1');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/items/publish') && $r['itemIds'] === ['i1']);
    expect($go()->remote_id)->toBe('i2');
    Livewire::test(Show::class, ['page' => $page->fresh()])->call('takeOffline');
    expect($page->fresh()->isOnline())->toBeFalse();
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/items/i2/live'));
});

it('knows a Shopify store address', function (string $typed, ?string $url) {
    expect(Shopify::store($typed))->toBe($url);
})->with([
    ['acme', 'https://acme.myshopify.com'], ['https://Acme.myshopify.com/admin', 'https://acme.myshopify.com'], ['acme.com', null],
    ['evil.com#.myshopify.com', null], ['a.b.myshopify.com', null], ['evil.com?x=.myshopify.com', null],
]);

it('connects Shopify with a client id and secret', function () {
    actAs(owner());
    $scopes = [['handle' => 'read_products']];
    Http::fake(['*/oauth/access_token' => Http::response(['access_token' => 'day-token', 'expires_in' => 86399]), '*/graphql.json' => function () use (&$scopes) {
        return Http::response(['data' => ['shop' => ['name' => 'Acme', 'primaryDomain' => ['url' => 'https://acme.com']], 'currentAppInstallation' => ['accessScopes' => $scopes]]]);
    }]);
    $form = Livewire::test(Index::class)->set('kind', 'shopify')->set('url', 'acme.com')->set('password', 'sec')->call('connect')->assertHasErrors('url')
        ->set('url', 'acme')->call('connect')->assertHasErrors('username')
        ->set('username', 'cid')->call('connect')->assertHasErrors('url')->assertSee('write_online_store_pages');
    $scopes[] = ['handle' => 'write_online_store_pages'];
    $form->call('connect')->assertHasNoErrors();
    expect(Site::sole())->name->toBe('Acme')->settings->toBe(['domain' => 'https://acme.com']);
    Http::assertSent(fn ($r) => $r->hasHeader('X-Shopify-Access-Token', 'day-token'));
});

it('publishes to Shopify and never touches a page of someone else', function () {
    actAs(owner());
    shopifySite();
    $page = approvedPage();
    $nodes = [];
    $owner = null;
    Http::fake(['*' => function ($r) use (&$nodes, &$owner) {
        $q = $r['query'];

        return Http::response(['data' => match (true) {
            str_contains($q, 'pages(first') => ['pages' => ['nodes' => $nodes]],
            str_contains($q, 'metafield(') => ['page' => $nodes ? ['metafield' => $owner ? ['value' => $owner] : null] : null],
            default => ['r' => ['page' => ['id' => 'gid://shopify/Page/1', 'handle' => 'boiler-repair-in-leeds'], 'userErrors' => []]],
        }]);
    }]);
    $go = function () use ($page) {
        Page::whereKey($page->id)->update(['status' => PageStatus::Approved]);
        PublishQueue::add($page->fresh());

        return $page->fresh();
    };
    $nodes = [['id' => 'gid://shopify/Page/9', 'handle' => 'boiler-repair-in-leeds']];
    expect($go())->status->toBe(PageStatus::Approved)->publish_error->toContain('another page');
    Http::assertNotSent(fn ($r) => str_contains($r['query'], 'mutation'));

    $nodes = [];
    expect($go())->status->toBe(PageStatus::Live)->live_url->toBe('https://acme.com/pages/boiler-repair-in-leeds')->remote_id->toBe('gid://shopify/Page/1');
    Http::assertSent(fn ($r) => str_contains($r['query'], 'pageCreate') && $r['variables']['page']['metafields'][0]['value'] === 'Meta & title');

    // Our own page is there, but the answer got lost.
    Page::whereKey($page->id)->update(['remote_id' => null]);
    $nodes = [['id' => 'gid://shopify/Page/1', 'handle' => 'boiler-repair-in-leeds']];
    $owner = $page->public_id;
    expect($go()->remote_id)->toBe('gid://shopify/Page/1');
    Http::assertSent(fn ($r) => str_contains($r['query'], 'pageUpdate') && $r['variables']['id'] === 'gid://shopify/Page/1');

    Livewire::test(Show::class, ['page' => $page->fresh()])->call('takeOffline');
    Http::assertSent(fn ($r) => str_contains($r['query'], 'isPublished: false'));
});

it('tells busy from broken at Shopify', function () {
    actAs(owner());
    $s = shopifySite();
    Http::fakeSequence()->push(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]])->push(['errors' => '[API] Invalid API key'], 401)->push(['errors' => [['message' => 'Field x']]]);
    foreach ([true, false, false] as $retry) {
        try {
            $s->publisher()->check();
            $this->fail();
        } catch (PublishException $e) {
            expect($e->retryable)->toBe($retry);
        }
    }
});

it('forgets the id of the old website when a page goes to another one', function () {
    actAs(owner());
    $old = shopifySite();
    $page = approvedPage();
    $page->forceFill(['site_id' => $old->id, 'remote_id' => 'gid://shopify/Page/1'])->save();
    $old->update(['is_default' => false]);
    webflowSite();
    Http::fake(['*' => Http::response(['id' => 'i1'], 202)]);
    PublishQueue::add($page->fresh());
    Http::assertSentCount(2); // looks for the address, then makes it
    expect($page->fresh()->remote_id)->toBe('i1');
});
