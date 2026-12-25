<?php

use App\Ai\AiProvider;
use App\Enums\Role;
use App\Jobs\SendSeoReport;
use App\Livewire\Pages\RowForm;
use App\Livewire\Seo\Advice;
use App\Livewire\Seo\Answers;
use App\Livewire\Seo\Index;
use App\Livewire\Seo\Links;
use App\Livewire\Seo\Maps;
use App\Livewire\Seo\Tools;
use App\Mail\SeoReportMail;
use App\Models\AiAnswer;
use App\Models\AiConnection;
use App\Models\GoogleConnection;
use App\Models\LinkProspect;
use App\Models\MapRank;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SearchDay;
use App\Models\SearchUpdate;
use App\Models\SeoAdvice;
use App\Models\SeoConnection;
use App\Models\SeoIdea;
use App\Models\SeoPage;
use App\Models\Site;
use App\Publishing\HtmlEdits;
use App\Publishing\PublishException;
use App\Search\SearchResults;
use App\Search\UpdateFeeds;
use App\Seo\PageFacts;
use App\Seo\Searches;
use App\Seo\SeoWork;
use App\Support\OutsideHttp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

/** A small real picture. */
function png(): string
{
    $i = imagecreatetruecolor(60, 40);
    ob_start();
    imagepng($i);

    return ob_get_clean();
}

it('changes only the links and image texts it should', function () {
    $html = '<p title="the alt text">Boiler repair &amp; more</p><h2>Boiler repair</h2><img title=\'x alt="no"\' src="/u/a-300x200.jpg" alt><img src="https://cdn.x/u/b.jpg?v=1" alt="Has one"><a class=x href="/old/">Old</a> <a href="https://other.com/old/">O</a>';
    [$out, $done] = HtmlEdits::alts($html, [['src' => 'https://example.com/u/a.jpg', 'alt' => 'A "red" boiler'], ['src' => '/u/b.jpg', 'alt' => 'Other']]);
    expect($done)->toBe([0])->and($out)->toContain('<img alt="A &quot;red&quot; boiler" title=\'x alt="no"\' src="/u/a-300x200.jpg">', 'title="the alt text"', 'alt="Has one"')
        ->and(HtmlEdits::withoutAlts($out, [['src' => '/u/a.jpg', 'alt' => 'A "red" boiler'], ['src' => '/u/b.jpg', 'alt' => 'Other']]))->toContain('<img alt="" title', 'alt="Has one"');
    [$out, $done] = HtmlEdits::links($html, [['from' => 'https://www.example.com/old', 'to' => 'https://example.com/new/?a=1&b=2'], ['text' => 'Boiler repair', 'to' => 'https://example.com/r/'], ['from' => '/none/', 'to' => null]], 'example.com');
    expect($done)->toBe([0, 1])->and($out)->toContain('<a class=x href="https://example.com/new/?a=1&amp;b=2">Old</a>', '<a href="https://other.com/old/">O</a>', '<p title="the alt text"><a href="https://example.com/r/">Boiler repair</a>', '<h2>Boiler repair</h2>');
});

it('sees which images need a text', function () {
    $f = PageFacts::read('<img src="/a.jpg"><img src="/line.png" alt=""><img class="wp-image-7" src="/c-300x200.jpg" alt=""><img src="data:image/gif;base64,x" data-src="/d.jpg"><img src="/pixel.gif" width="1"><img src="/e.jpg" alt="Yes">');
    expect($f->bareImages)->toBe(['/a.jpg', '/c-300x200.jpg', '/d.jpg'])->and($f->imagesWithoutAlt)->toBe(4)->and($f->alts)->toBe(['e.jpg' => 'Yes']);
});

it('shows pictures to each kind of AI', function (string $provider, array $answer, callable $sees) {
    Http::fake(['*' => Http::response($answer)]);
    AiProvider::for($provider)->write('k', 'm', 's', 'u', [['mime' => 'image/png', 'data' => 'QUJD']]);
    Http::assertSent(fn (Request $r) => $sees($r));
})->with([
    ['openai', ['choices' => [['message' => ['content' => '{}']]]], fn () => fn ($r) => $r['messages'][1]['content'][1] === ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,QUJD']]],
    ['anthropic', ['content' => []], fn () => fn ($r) => $r['messages'][0]['content'][0] === ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/png', 'data' => 'QUJD']]],
    ['gemini', ['candidates' => []], fn () => fn ($r) => $r['contents'][0]['parts'][0] === ['inlineData' => ['mimeType' => 'image/png', 'data' => 'QUJD']]],
]);

it('describes images with the AI, after approval, and takes the texts back', function () {
    actAs(owner());
    site();
    ai();
    FakeWeb::start();
    $img = '<img src="/uploads/van.png"><img src="/uploads/line.png"><img src="/gone.png">';
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', 'A description that is long enough to be fine here.', LONG_TEXT, $img), '/uploads/van.png' => png(), '/uploads/line.png' => png()];
    runReport();
    $issue = issue('images', '/');
    expect($issue->details['images'])->toBe(['https://example.com/uploads/van.png', 'https://example.com/uploads/line.png', 'https://example.com/gone.png']);
    FakeWeb::$ai = [['texts' => ['White van in front of a brick house', null]]];
    SeoWork::prepare($issue);
    $issue->refresh();
    expect($issue->error)->toBeNull()->and($issue->proposal['images'])->toEqual([['src' => 'https://example.com/uploads/van.png', 'alt' => 'White van in front of a brick house']])->and($issue->proposal['notes'])->toHaveCount(2);
    Livewire::test(Index::class)->call('show', 'approve')->assertSee('White van in front of a brick house')->call('approve', $issue->id);
    expect($issue->fresh()->status)->toBe('fixed')->and(FakeWeb::$pages['/'])->toContain('alt="White van');
    Livewire::test(Index::class)->call('undo', $issue->id);
    expect(FakeWeb::$pages['/'])->not->toContain('White van')->and($issue->fresh()->status)->toBe('ignored');
});

it('emails the report once a month, and lets a reader stop it', function () {
    Mail::fake();
    $owner = actAs(owner());
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', 'x', LONG_TEXT)];
    $form = Livewire::test(Tools::class)->set('url', 'https://example.com')->call('saveWebsite')->set('readers', 'no address')->call('saveReaders')->assertHasErrors('readers')
        ->set('readers', 'Ann@example.com, bob@example.com')->call('saveReaders')->assertHasNoErrors();
    $ws = $owner->currentWorkspace;
    SendSeoReport::dispatchSync($ws->id);
    Mail::assertNothingQueued(); // Nothing was checked yet, so the month is not used up either.
    runReport();
    SendSeoReport::dispatchSync($ws->id);
    SendSeoReport::dispatchSync($ws->id);
    Mail::assertQueuedCount(2);
    $mail = null;
    Mail::assertQueued(SeoReportMail::class, function ($m) use (&$mail) {
        $mail = $m->hasTo('bob@example.com') ? $m : $mail;

        return true;
    });
    $mail->assertSeeInHtml('Website health')->assertSeeInText('Stop these emails: http')->assertHasSubject('SEO report for Northwind Roofing, '.now()->format('F Y'));
    auth()->logout();
    $this->get($mail->stop)->assertOk()->assertSee('Stop the monthly report?');
    expect($ws->fresh()->seo['report_to'])->toHaveCount(2);
    $this->post($mail->stop)->assertOk();
    $this->post(str_replace('signature=', 'signature=0', $mail->stop))->assertForbidden();
    expect($ws->fresh()->seo['report_to'])->toBe(['ann@example.com'])->and($ws->fresh()->seo['url'])->toBe('https://example.com');
});

it('starts a page from the content plan', function () {
    $owner = actAs(owner());
    $idea = SeoIdea::create(['title' => 'What a new boiler costs', 'action' => 'new', 'brief' => ['searches' => [['term' => 'boiler cost', 'volume' => 700, 'place' => null]], 'why' => '', 'sections' => ['Parts of the price', 'Fitting'], 'questions' => ['How long does it take?'], 'facts' => ['Your prices']]]);
    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::withQueryParams(['idea' => $idea->id])->test(RowForm::class)->assertSee('Your prices')->call('useGuide')->assertForbidden();
    actAs($owner);
    $form = Livewire::withQueryParams(['idea' => $idea->id])->test(RowForm::class)->call('useGuide')->assertSet('values.search', 'boiler cost')->assertSet('values.points', "Parts of the price\nFitting");
    expect(PageType::sole()->isActive())->toBeTrue();
    $form->set('values.facts', "From 2,200 pounds with us\n140 boilers fitted last year")->call('save')->assertHasNoErrors();
    $page = Page::sole();
    expect($page)->url_path->toBe('/what-a-new-boiler-costs/')->problems->toBe([])->and($idea->fresh())->status->toBe('done')->page_id->toBe($page->id);
    $this->get('/seo/plan')->assertOk();
    // The next idea finds the page type.
    $next = SeoIdea::create(['title' => 'Second', 'brief' => $idea->brief, 'action' => 'new']);
    Livewire::withQueryParams(['idea' => $next->id])->test(RowForm::class)->assertSet('values.topic', 'Second')->assertDontSee('Set up "Article');
});

it('fixes Shopify pages that were not made here, and undoes it', function () {
    actAs(owner());
    Site::create(['name' => 'Acme', 'kind' => 'shopify', 'url' => 'https://acme.myshopify.com', 'secret' => 'shpat_x', 'is_default' => true, 'settings' => ['domain' => 'https://example.com']]);
    $store = ['product' => ['id' => 'P1', 'descriptionHtml' => '<p>See <a href="/pages/old">old</a></p>', 'seo' => ['title' => 'T', 'description' => null]], 'alt' => '', 'article' => ['id' => 'A1', 'handle' => 'x', 'body' => '', 'blog' => ['handle' => 'news'], 'title' => ['value' => 'Was', 'type' => 'string'], 'description' => null]];
    $sent = [];
    Http::fake(function (Request $r) use (&$store, &$sent) {
        $q = $r['query'];
        $v = $r['variables'] ?? [];
        if (str_contains($q, 'mutation')) {
            $sent[] = [$q, $v];
            if (isset($v['it']['descriptionHtml'])) {
                $store['product']['descriptionHtml'] = $v['it']['descriptionHtml'];
            }
            if (isset($v['files'])) {
                $store['alt'] = $v['files'][0]['alt'];
            }

            return Http::response(['data' => ['r' => ['it' => ['id' => 'P1', 'html' => $store['product']['descriptionHtml']], 'userErrors' => []]]]);
        }

        return Http::response(['data' => match (true) {
            str_contains($q, 'productByIdentifier') => ['it' => $v['by']['handle'] === 'boiler' ? $store['product'] : null],
            str_contains($q, 'media(') => ['product' => ['media' => ['nodes' => [['id' => 'M1', 'alt' => $store['alt'], 'image' => ['url' => 'https://cdn.shopify.com/s/files/1/files/Van.jpg?v=3']], []]]]],
            str_contains($q, 'articles(') => ['all' => ['nodes' => [['blog' => ['handle' => 'other']] + $store['article'], $store['article']]]],
        }]);
    });
    $shop = Site::sole()->publisher();
    $url = 'https://example.com/collections/all/products/boiler';
    expect($shop->supports('links', 'https://example.com/'))->toBeFalse()->and($shop->supports('links', 'https://example.com/fr/products/boiler'))->toBeFalse();
    expect(fn () => $shop->checkSnippet('https://example.com/products/none'))->toThrow(PublishException::class, 'did not find');

    expect($shop->setSnippet($url, 'New', 'Text'))->toBe(['title' => 'T', 'description' => ''])->and($sent[0][1]['it'])->toBe(['id' => 'P1', 'seo' => ['title' => 'New', 'description' => 'Text']]);
    $edit = [['from' => 'https://example.com/pages/old', 'to' => 'https://example.com/pages/new']];
    expect($shop->editLinks($url, $edit, check: true))->toBe(['done' => [0], 'kept' => null])->and($sent)->toHaveCount(1);
    $made = $shop->editLinks($url, $edit);
    expect($store['product']['descriptionHtml'])->toContain('/pages/new');
    $shop->undoLinks($url, $made['kept']);
    expect($store['product']['descriptionHtml'])->toBe('<p>See <a href="/pages/old">old</a></p>');
    expect(fn () => $shop->undoLinks($url, $made['kept']))->toThrow(PublishException::class, 'changed again');

    $images = [['src' => 'https://example.com/cdn/shop/files/Van_600x.jpg?v=3&width=600', 'alt' => 'A van']];
    expect($shop->describeImages($url, $images))->toBe([0])->and($store['alt'])->toBe('A van')->and($shop->describeImages($url, $images))->toBe([]);
    $shop->undoImages($url, $images);
    expect($store['alt'])->toBe('');

    $sent = [];
    expect($shop->setSnippet('https://example.com/blogs/news/x', '', 'Desc'))->toBe(['title' => 'Was', 'description' => ''])
        ->and($sent[0][1]['it']['metafields'])->toBe([['namespace' => 'global', 'key' => 'description_tag', 'type' => 'single_line_text_field', 'value' => 'Desc']])->and($sent[1][1]['all'][0]['key'])->toBe('title_tag');
});

it('fixes Webflow pages, but never publishes what others left unfinished', function () {
    actAs(owner());
    Site::create(['name' => 'Acme', 'kind' => 'webflow', 'url' => 'https://example.com/places', 'secret' => 't', 'is_default' => true, 'settings' => ['collection' => 's1/c1', 'body' => 'text', 'title' => null, 'description' => null]]);
    $live = ['name' => 'X', 'slug' => 'x', 'body' => '<p>Our boiler repair team</p>', 'seo-title' => 'Old'];
    $draft = $live;
    $updated = '2026-12-01T00:00:00Z';
    $field = fn ($slug, $type) => ['slug' => $slug, 'type' => $type, 'isEditable' => true];
    Http::fake(function (Request $r) use (&$live, &$draft, &$updated, $field) {
        $path = parse_url($r->url(), PHP_URL_PATH);

        return Http::response(match (true) {
            $r->method() === 'PATCH' => ['fieldData' => $live = $draft = $r['fieldData'] + $live],
            $r->method() !== 'GET' => ['ok' => true],
            str_ends_with($path, '/s1/pages') => ['pages' => [['id' => 'p1', 'publishedPath' => '/about', 'collectionId' => null, 'draft' => false, 'archived' => false, 'lastUpdated' => $updated, 'seo' => ['title' => 'About', 'description' => null]]], 'pagination' => ['total' => 1]],
            str_ends_with($path, '/sites/s1') => ['id' => 's1', 'lastPublished' => '2026-12-02T00:00:00Z', 'customDomains' => [['id' => 'd1', 'url' => 'example.com']]],
            str_ends_with($path, '/s1/collections') => ['collections' => [['id' => 'c2', 'slug' => 'blog']]],
            str_ends_with($path, '/items/live') => ['items' => [['id' => 'i1', 'fieldData' => $live]]],
            str_ends_with($path, '/items/i1') => ['id' => 'i1', 'fieldData' => $draft],
            str_ends_with($path, '/collections/c2') => ['fields' => [$field('body', 'RichText'), $field('seo-title', 'PlainText'), $field('seo-description', 'PlainText')]],
        });
    });
    $w = Site::sole()->publisher();
    expect($w->supports('links', 'https://example.com/about'))->toBeFalse()->and($w->supports('snippet', 'https://example.com/about'))->toBeTrue();
    expect($w->setSnippet('https://example.com/about', 'New', 'Text'))->toBe(['title' => 'About', 'description' => '']);
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/pages/p1') && $r['seo'] === ['title' => 'New', 'description' => 'Text']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sites/s1/publish') && $r['pageId'] === 'p1' && $r['customDomains'] === ['d1'] && $r['publishToWebflowSubdomain'] === false);
    $updated = '2026-12-03T00:00:00Z';
    expect(fn () => $w->setSnippet('https://example.com/about', 'New', 'Text'))->toThrow(PublishException::class, 'not published yet');

    expect($w->setSnippet('https://example.com/blog/x', 'New', 'Text'))->toBe(['title' => 'Old', 'description' => ''])->and($live['seo-description'])->toBe('Text');
    $made = $w->editLinks('https://example.com/blog/x', [['text' => 'boiler repair', 'to' => 'https://example.com/r']]);
    expect($live['body'])->toBe('<p>Our <a href="https://example.com/r">boiler repair</a> team</p>');
    $w->undoLinks('https://example.com/blog/x', $made['kept']);
    expect($live['body'])->toBe('<p>Our boiler repair team</p>');
    $draft['name'] = 'Half done';
    expect(fn () => $w->editLinks('https://example.com/blog/x', []))->toThrow(PublishException::class, 'not published yet');
});

it('measures the place in Google Maps and keeps nothing else of Google', function () {
    $owner = actAs(owner());
    Http::fake(function (Request $r) {
        if (str_contains($r->url(), ':searchText')) {
            $fields = $r->header('X-Goog-FieldMask')[0];
            if ($fields !== 'places.id') {
                return Http::response(['places' => [['id' => 'ME', 'displayName' => ['text' => 'Northwind Roofing Ltd'], 'formattedAddress' => 'Leeds']]]);
            }
            $north = ($r['locationBias']['circle']['center']['latitude'] ?? 0) > 53.81;

            return Http::response(['places' => [['id' => 'A'], ['id' => $north ? 'B' : 'ME']]]);
        }

        return Http::response(['id' => 'ME', 'location' => ['latitude' => 53.8, 'longitude' => -1.55], 'displayName' => ['text' => 'Northwind Roofing Ltd'], 'websiteUri' => 'https://facebook.com/x', 'rating' => 4.7, 'userRatingCount' => 31, 'nationalPhoneNumber' => '0113 496 0000', 'photos' => [[]]]);
    });
    $this->get('/seo/maps')->assertOk()->assertSee('Places API (New)');
    $form = Livewire::test(Maps::class)->set('key', 'short')->call('saveKey')->assertHasErrors('key')->set('key', str_repeat('k', 39))->call('saveKey')->assertHasNoErrors()
        ->call('find')->assertSee('Northwind Roofing Ltd')->call('choose', 0)->set('terms', "Roofer\nroof repair")->call('saveTerms')->assertHasNoErrors();
    expect(GoogleConnection::sole()->places_key)->toBe(str_repeat('k', 39))->and(MapRank::count())->toBe(2)->and(MapRank::where('term', 'roofer')->sole())->ranks->toBe([null, null, null, 2, 2, 2, 2, 2, 2])->and(MapRank::first()->top())->toBe(6);
    $w = $owner->currentWorkspace->fresh();
    $w->forceFill(['seo' => ['url' => 'https://northwind.example', 'company' => ['name' => 'Northwind Roofing', 'phone' => '+44 113 496 0000']] + $w->seo])->save();
    actAs($owner->fresh());
    Livewire::test(Maps::class)->assertSee('from 6 of 9 points')->call('look')->assertSee('Rated 4.7 by 31')->assertSee('links to facebook.com')->assertSee('The phone number is the same')->assertSee('is 1 photo');
    expect(json_encode($w->fresh()->seo))->not->toContain('Ltd');
    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(Maps::class)->call('saveKey')->assertForbidden();
});

it('finds websites that link to competitors only', function (string $tool) {
    $owner = actAs(owner());
    $owner->currentWorkspace->forceFill(['seo' => ['url' => 'https://www.example.com', 'competitors' => ['rival.com', 'other.com']]])->save();
    actAs($owner->fresh());
    SeoConnection::create(['tool' => $tool, 'api_key' => 'k']);
    $lists = ['example.com' => ['have.org' => 40], 'rival.com' => ['have.org' => 40, 'news.org' => 55, 'facebook.com' => 60, 'guild.org' => 30], 'other.com' => ['guild.org' => 30, 'rival.com' => 20]];
    Http::fake(function (Request $r) use (&$lists, $tool) {
        $rows = collect($lists[$r['url'] ?? $r['target']])->map(fn ($a, $d) => ['domain' => $d, 'domain_score' => $a, 'domain_rating' => $a + 0.2])->values()->all();

        return Http::response($tool === 'semrush' ? ['data' => $rows] : ['refdomains' => $rows]);
    });
    $screen = Livewire::test(Links::class)->call('find', $tool)->assertSeeInOrder(['guild.org', 'news.org'])->assertDontSee('have.org')->assertDontSee('facebook.com');
    expect(LinkProspect::count())->toBe(2)->and(LinkProspect::where('domain', 'guild.org')->sole()->rivals)->toBe(['rival.com', 'other.com']);
    $screen->call('mark', LinkProspect::where('domain', 'news.org')->value('id'), 'asked');
    $lists['example.com']['news.org'] = 55;
    $screen->call('find', $tool);
    expect(LinkProspect::where('domain', 'news.org')->sole()->status)->toBe('won');
    actAs(owner('B'));
    expect(LinkProspect::count())->toBe(0);
})->with(['semrush', 'ahrefs']);

/** Numbers, a checked website and an AI that also searches the web. */
function aiSearch(array &$said): void
{
    Http::fake(function (Request $r) use (&$said) {
        if (str_ends_with($r->url(), '/responses')) {
            return Http::response(['output' => [['type' => 'web_search_call'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $said['openai'], 'annotations' => [['type' => 'url_citation', 'url' => 'https://www.rival.com/x?utm_source=openai']]]]]]]);
        }
        if (str_ends_with($r->url(), '/messages')) {
            $back = count($r['messages']) > 1;

            return Http::response($back ? ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Try them.', 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://example.com/roof']]]]]
                : ['stop_reason' => 'pause_turn', 'content' => [['type' => 'server_tool_use', 'id' => 's', 'name' => 'web_search', 'input' => new stdClass]]]);
        }

        return str_contains($r->url(), 'chat/completions') ? Http::response(['choices' => [['message' => ['content' => json_encode($said['json'])]]]]) : Http::response('', 404);
    });
}

it('asks AI assistants what customers ask and sees who they name', function () {
    $owner = actAs(owner());
    $owner->currentWorkspace->forceFill(['seo' => ['url' => 'https://www.example.com', 'competitors' => ['rival.com'], 'company' => ['name' => 'Northwind Roofing Ltd.', 'country' => 'GB']]])->save();
    actAs($owner->fresh());
    $said = ['openai' => 'Ask Rivals or others.'];
    aiSearch($said);
    $this->get('/seo/ai')->assertOk()->assertSee('AI keys');
    ai();
    AiConnection::create(['provider' => 'anthropic', 'api_key' => 'k', 'model' => 'claude-opus-5-6', 'models' => [], 'is_default' => false]);
    $screen = Livewire::test(Answers::class)->set('questions', 'short')->call('save')->assertHasErrors('questions')->set('questions', "Who repairs roofs in Leeds?\nWhat does a new roof cost?")->call('save')->call('ask');
    expect(AiAnswer::count())->toBe(4)
        ->and(AiAnswer::where('provider', 'openai')->first())->named->toBeFalse()->linked->toBeFalse()->rivals->toBe(['rival.com'])->sources->toBe(['rival.com'])
        ->and(AiAnswer::where('provider', 'anthropic')->first())->named->toBeFalse()->linked->toBeTrue();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/responses') && $r['tools'] === [['type' => 'web_search', 'user_location' => ['type' => 'approximate', 'country' => 'GB']]]);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && str_contains($r->body(), '"input":{}'));
    $screen->assertSee('rival.com')->assertSee('0 of 2');
    // Claude has the page as its source, so nothing is missed. Without Claude both are, and go into the plan.
    expect(AiAnswer::missed()->all())->toBe([]);
    AiConnection::where('provider', 'anthropic')->delete();
    $this->travel(1)->minutes();
    $screen->call('ask');
    expect(AiAnswer::round())->toHaveCount(2)->and(AiAnswer::round(1))->toHaveCount(4)->and(Searches::forPlan()->keys()->all())->toBe(['who repairs roofs in leeds?', 'what does a new roof cost?']);
    $said['openai'] = 'I would call Northwind Roofing in Leeds.';
    $this->travel(1)->minutes();
    $screen->call('ask')->assertSee('2 of 2')->assertSee('0 of 2 the time before');
    actAs(member($owner->currentWorkspace, Role::Viewer));
    Livewire::test(Answers::class)->call('ask')->assertForbidden();
});

it('brings what Google showed in its AI answers', function () {
    actAs(owner());
    $g = new GoogleConnection(['client_email' => 'a@b.co', 'private_key' => json_decode(keyFile(), true)['private_key'], 'property' => 'sc-domain:example.com']);
    $g->save();
    $known = true;
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), '*/searchAnalytics/query' => function (Request $r) use (&$known) {
        if (($r['scope'] ?? '') !== 'generativeAi') {
            return Http::response([]);
        }
        $row = fn ($k) => ['keys' => [$k], 'clicks' => 2, 'impressions' => $r['endDate'] < now()->subDays(20)->format('Y-m-d') ? 40 : 90, 'ctr' => 0.02]; // no position

        return $known ? Http::response(['rows' => [$row($r['dimensions'] === ['page'] ? 'https://example.com/a' : '2026-12-01')]]) : Http::response(['error' => ['message' => 'Invalid scope']], 400);
    }]);
    SearchResults::update($g);
    expect($g->fresh()->ai)->toEqual(['clicks' => 2, 'impressions' => 90, 'prev_clicks' => 2, 'prev_impressions' => 40, 'pages' => [['url' => 'https://example.com/a', 'clicks' => 2, 'impressions' => 90]]]);
    Livewire::test(Answers::class)->assertSee('90')->assertSee('/a');
    $known = false;
    SearchResults::update($g);
    expect($g->fresh())->ai->toBeNull()->last_error->toBeNull();
});

it('follows the news of search engines and shows what an update did', function () {
    actAs(owner());
    Http::fake([
        'status.search.google.com/*' => Http::response([
            ['id' => 'a1', 'service_key' => 'rGHU1u87FJnkP6W2GwMi', 'external_desc' => 'Autumn core update', 'begin' => now()->subDays(40)->toIso8601String(), 'end' => now()->subDays(30)->toIso8601String(), 'uri' => 'incidents/a1', 'most_recent_update' => ['text' => 'Complete.']],
            ['id' => 'a2', 'service_key' => 'other', 'external_desc' => 'Crawling issue', 'begin' => now()->subDays(4)->toIso8601String(), 'uri' => 'incidents/a2'],
        ]),
        'developers.google.com/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><item><title>New &amp; better</title><link>https://developers.google.com/x</link><description>&lt;p&gt;Text &lt;b&gt;here&lt;/b&gt;&lt;/p&gt;</description><pubDate>'.now()->subDays(3)->toRfc2822String().'</pubDate></item><item><title>Bad</title><link>javascript:alert(1)</link><pubDate>'.now()->toRfc2822String().'</pubDate></item></channel></rss>'),
        'blogs.bing.com/*' => Http::response('no xml'),
    ]);
    UpdateFeeds::fetch();
    UpdateFeeds::fetch();
    expect(SearchUpdate::orderBy('begins_at')->pluck('title')->all())->toBe(['Autumn core update', 'New & better'])->and(SearchUpdate::where('source', 'google')->sole()->text)->toBe('Text here');
    foreach (range(1, 60) as $n) {
        SearchDay::create(['day' => now()->subDays($n)->toDateString(), 'clicks' => $n > 35 ? 20 : 15, 'impressions' => 1, 'position' => 1]);
    }
    Livewire::test(Advice::class)->assertSee('Autumn core update')->assertSee('20 to 15')->assertSee('-25%');
});

it('lets the advisor say what to do next, without made-up facts', function () {
    $owner = actAs(owner());
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', 'x', LONG_TEXT)];
    ai();
    Livewire::test(Advice::class)->call('write')->assertSee('Check your website first');
    site();
    FakeWeb::$ai = [['summary' => 'Fine.']];
    runReport();
    $home = SeoPage::sole()->url;
    FakeWeb::$ai = [['summary' => 'Two things matter.', 'items' => [
        ['title' => 'Answer first', 'why' => 'The page starts slowly.', 'how' => ['Put it at the top'], 'area' => 'ai', 'where' => 'website', 'url' => $home, 'text' => 'We fitted 98765 boilers.'],
        ['title' => 'Set up <b>Maps</b>', 'why' => 'Not there.', 'how' => 'x', 'area' => 'magic', 'where' => 'seo.maps', 'url' => 'https://evil.com', 'text' => 'Free'],
        'nonsense',
    ]]];
    $screen = Livewire::test(Advice::class)->call('write')->assertSee('Two things matter.')->assertSee('Set up Maps')->assertDontSee('98765')->assertDontSee('evil.com');
    $screen->call('tick', 0)->call('tick', 99)->assertStatus(404);
    expect(SeoAdvice::sole()->items[0]['done'])->toBeTrue()->and(SeoAdvice::sole()->items[1])->area->toBe('content')->text->toBeNull();
    Livewire::test(Advice::class)->set('agent', true);
    expect($owner->currentWorkspace->fresh()->seo['agent'])->toBeTrue();
    actAs(member($owner->currentWorkspace, Role::Viewer));
    Livewire::test(Advice::class)->call('tick', 0)->assertForbidden();
});
