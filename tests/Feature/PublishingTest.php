<?php

use App\Enums\PageStatus;
use App\Enums\Role;
use App\Jobs\PublishPage;
use App\Livewire\Pages\Index as PageIndex;
use App\Livewire\Pages\RowForm;
use App\Livewire\Pages\Show;
use App\Livewire\Sites\Index;
use App\Models\Page;
use App\Models\Site;
use App\Publishing\PageHtml;
use App\Support\OutsideHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

it('connects WordPress after a check, with an encrypted password', function () {
    actAs(owner());
    Http::fakeSequence()->push(['code' => 'rest_no_route'], 404)->push(['code' => 'incorrect_password'], 401)->push('', 301, ['Location' => 'https://www.example.com/'])
        ->push(['can_publish' => true, 'pretty_links' => false])->push(['can_publish' => true, 'pretty_links' => true]);
    $form = Livewire::test(Index::class)->set('url', 'https://example.com/wp-admin/')->set('username', 'ann')->set('password', 'abcd efgh');
    foreach (['plugin was not found', 'refused the user name', 'https://www.example.com/', 'plain links'] as $message) {
        $form->call('connect')->assertHasErrors('url')->assertSee($message);
    }
    $form->call('connect')->assertHasNoErrors()->assertSee('example.com');
    expect(Site::first())->url->toBe('https://example.com')->is_default->toBeTrue()->and(DB::table('sites')->value('secret'))->not->toContain('abcd');
});

it('publishes an approved page, and updates it after a new approval', function () {
    actAs(owner());
    site();
    Http::fake(['*' => Http::response(['post_id' => 7, 'url' => 'https://example.com/boiler-repair-in-leeds/'])]);
    $page = approvedPage();
    Livewire::test(Show::class, ['page' => $page])->call('publish')->assertSee('Take offline');
    expect($page->fresh())->status->toBe(PageStatus::Live)->live_revision->toBe(1)->remote_id->toBe('7');
    Http::assertSent(fn ($r) => $r['id'] === $page->public_id && $r['path'] === '/boiler-repair-in-leeds/' && str_contains($r['html'], '<p>One &lt;b&gt;</p>') && $r->hasHeader('Authorization'));

    Livewire::test(Show::class, ['page' => $page->fresh()])->call('edit')->set('form.sections.intro', 'New text')->call('saveEdit')->assertSee('Version 1 is still online')->call('delete');
    expect($page->fresh()->status)->toBe(PageStatus::ToCheck);
    Livewire::test(Show::class, ['page' => $page->fresh()])->call('approve')->call('publish');
    expect($page->fresh())->status->toBe(PageStatus::Live)->live_revision->toBe(2);
});

it('gives the page back with the reason when the website says no', function () {
    actAs(owner());
    site();
    Http::fakeSequence()->push(['code' => 'psc_taken', 'message' => 'The website already has another page at /x/.'], 409)->push('', 503);
    $page = approvedPage();
    Livewire::test(Show::class, ['page' => $page])->call('publish')->assertSee('already has another page');
    expect($page->fresh()->status)->toBe(PageStatus::Approved);

    Page::whereKey($page->id)->update(['status' => PageStatus::Publishing]);
    $job = (new PublishPage($page->workspace_id, $page->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    $job->assertReleased(20);
    $job->failed(null);
    expect($page->fresh()->status)->toBe(PageStatus::Approved);
});

it('publishes only approved pages in bulk, and only for people who may', function () {
    $owner = actAs(owner());
    $page = approvedPage();
    $other = approvedPage('York');
    Page::whereKey($other->id)->update(['status' => PageStatus::ToCheck]);
    Livewire::test(PageIndex::class)->call('publish');
    expect($page->fresh()->status)->toBe(PageStatus::Approved);

    site('webhook');
    Http::fake(['*' => Http::response('')]);
    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(PageIndex::class)->call('publish')->assertForbidden();
    Livewire::test(Show::class, ['page' => $page])->call('publish')->assertForbidden();
    Livewire::test(Show::class, ['page' => $page])->call('takeOffline')->assertForbidden();
    Livewire::test(Index::class)->call('connect')->assertForbidden();
    $this->get('/pages/export')->assertForbidden();

    actAs($owner);
    Livewire::test(PageIndex::class)->call('publish');
    expect($page->fresh()->status)->toBe(PageStatus::Live)->and($other->fresh()->status)->toBe(PageStatus::ToCheck);
});

it('signs webhooks and refuses a dangerous link in the answer', function () {
    actAs(owner());
    Http::fake(['*' => Http::response(['id' => 5, 'url' => 'javascript:alert(1)'])]);
    $screen = Livewire::test(Index::class)->set('kind', 'webhook')->set('url', 'https://example.com/hook')->call('connect')->assertHasNoErrors();
    $secret = Site::first()->secret;
    expect($screen->get('newSecret'))->toBe($secret);
    $page = approvedPage();
    Livewire::test(Show::class, ['page' => $page])->call('publish');
    Http::assertSent(fn ($r) => str_contains($r->body(), 'page.published')
        && $r->header('X-Page-Studio-Signature')[0] === 'sha256='.hash_hmac('sha256', $r->header('X-Page-Studio-Timestamp')[0].'.'.$r->body(), $secret));
    expect($page->fresh())->live_url->toBeNull()->status->toBe(PageStatus::Live);
});

it('takes a page offline, and keeps it online when the website does not answer', function () {
    actAs(owner());
    $site = site();
    $page = approvedPage();
    $page->forceFill(['status' => PageStatus::Live, 'live_revision' => 1, 'site_id' => $site->id, 'published_at' => now()])->save();
    Livewire::test(RowForm::class, ['page' => $page])->set('values.city', 'Hull')->call('save')->assertHasErrors('form');

    Http::fakeSequence()->push('', 500)->push(['offline' => true]);
    Livewire::test(Show::class, ['page' => $page])->call('takeOffline');
    expect($page->fresh()->isOnline())->toBeTrue();
    Livewire::test(Show::class, ['page' => $page])->call('takeOffline');
    expect($page->fresh())->status->toBe(PageStatus::Approved)->live_revision->toBeNull();
});

it('downloads the pages and the plugin as zip files', function () {
    actAs(owner());
    $this->get('/pages/export')->assertRedirect(route('sites'));
    $page = approvedPage();
    $names = function ($res) {
        $zip = new ZipArchive;
        $zip->open($res->getFile()->getPathname());

        return [$zip->getNameIndex(0), $zip->getFromIndex(0)];
    };
    [$name, $html] = $names($this->get('/pages/export')->assertOk());
    expect($name)->toBe('boiler-repair-in-leeds/index.html')->and($html)->toContain('<title>Meta &amp; title</title>', '<h1>Boiler repair in Leeds</h1>', '<h3>Q?</h3>');
    expect($names($this->get('/websites/wordpress-plugin')->assertOk())[0])->toBe('page-studio-connector/page-studio-connector.php')
        ->and(PageHtml::body($page, $page->content, 'Co'))->not->toContain('<b>');
    $this->get('/websites')->assertOk()->assertSee('Download 1 page');
});
