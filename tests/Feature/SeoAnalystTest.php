<?php

use App\Enums\Role;
use App\Jobs\MakeSeoPlan;
use App\Jobs\RefreshRelatedPages;
use App\Livewire\Pages\Show;
use App\Livewire\Seo\Index;
use App\Livewire\Seo\Keywords;
use App\Livewire\Seo\Plan;
use App\Livewire\Seo\Tools;
use App\Models\GoogleConnection;
use App\Models\SearchDay;
use App\Models\SearchRow;
use App\Models\SeoConnection;
use App\Models\SeoIdea;
use App\Models\SeoPage;
use App\Models\ToolKeyword;
use App\Models\TrackedKeyword;
use App\Publishing\PageHtml;
use App\Search\SearchResults;
use App\Seo\PageFacts;
use App\Seo\Phrases;
use App\Seo\Robots;
use App\Seo\Searches;
use App\Seo\SeoWork;
use App\Support\OutsideHttp;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

function row(string $kind, string $path, ?string $term, array $n): void
{
    $url = "https://example.com$path";
    SearchRow::create(['kind' => $kind, 'hash' => sha1(SearchResults::key($url)), 'url' => $url, 'term' => $term] + $n + ['clicks' => 0, 'impressions' => 0, 'position' => 0, 'prev_clicks' => 0, 'prev_impressions' => 0, 'prev_position' => null]);
}

const GOOD_DESCRIPTION = 'A description of about the right length that says what the reader will find on this page.';

it('reads robots.txt the way Google does', function () {
    $r = new Robots("User-agent: *\nDisallow: /a/\nAllow: /a/b\nDisallow: /*.pdf$ # files\n\nUser-agent: OAI-SearchBot\nUser-agent: Claude-SearchBot\nDisallow: /\n\nUser-agent: GPTBot\nDisallow: /");
    expect($r->allows('/a/x'))->toBeFalse()->and($r->allows('/a/b/c'))->toBeTrue()->and($r->allows('/x.pdf'))->toBeFalse()->and($r->allows('/x.pdf.html'))->toBeTrue()
        ->and($r->shutsOut())->toBe(['ChatGPT', 'Claude'])->and((new Robots(''))->allows('/'))->toBeTrue()
        ->and((new Robots("User-agent: *\nDisallow:"))->allows('/x'))->toBeTrue()->and((new Robots("User-agent: *\nDisallow: /"))->shutsOut())->toBe([]);
});

it('finds words that can carry a link', function () {
    expect(Phrases::in('We also do radiator flushing for all homes.', Phrases::of('Radiator flushing for homes | Co')))->toBe('radiator flushing')
        ->and(Phrases::in('The subradiator flushings', ['radiator flushing']))->toBeNull()->and(Phrases::of('Contact'))->toBe([]);
});

it('sees structured data, language and unsafe files', function () {
    $f = PageFacts::read('<html lang="de"><head><script type="application/ld+json">{"@graph":[{"@type":["Plumber","Organization"]},{"@type":"WebSite"}]}</script><script type="application/ld+json">{broken</script></head><body><img src="http://x.com/a.png"></body></html>');
    expect($f->schema)->toContain('Plumber', 'Organization', 'WebSite')->and($f->lang)->toBe('de')->and($f->viewport)->toBeFalse()->and($f->insecure)->toBe(1);
});

it('finds what only shows on the whole website', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    $page = fn ($title, $text, $more = '') => FakeWeb::html($title, GOOD_DESCRIPTION." $title", $text, $more);
    FakeWeb::$pages = [
        '/robots.txt' => "User-agent: *\nDisallow: /shut/\nSitemap: https://example.com/map.xml",
        '/map.xml' => '<urlset><url><loc>https://example.com/lonely/</loc></url><url><loc>https://example.com/shut/</loc></url></urlset>',
        '/' => $page('Home of the boiler people', LONG_TEXT.' '.LONG_TEXT, '<a href="/one/">1</a><a href="/twin/">t</a>'),
        '/twin/' => $page('Twin of the home page', LONG_TEXT.' '.LONG_TEXT.' More.'),
        '/one/' => $page('First step of the way', 'Aa', '<a href="/two/">2</a>'), '/two/' => $page('Second step of the way', 'Bb', '<a href="/three/">3</a>'),
        '/three/' => $page('Third step of the way', 'Cc', '<a href="/four/">4</a>'), '/four/' => $page('Fourth step of the way', 'Dd'),
        '/lonely/' => $page('Radiator flushing for homes', 'Ee'), '/shut/' => $page('Shut out by a rule here', 'Ff'),
    ];
    $report = runReport();
    expect(issue('orphan', '/lonely/')?->level)->toBe('warning')->and(issue('orphan', '/two/'))->toBeNull()->and(issue('deep', '/four/'))->not->toBeNull()->and(issue('deep', '/three/'))->toBeNull()
        ->and(issue('duplicate', '/twin/'))->not->toBeNull()->and(issue('robots', '/shut/')->level)->toBe('error')->and(issue('schema', '/'))->not->toBeNull()->and(issue('setup', '/'))->toBeNull()
        ->and($report->score)->toBeGreaterThan(20)->toBeLessThan(100)
        ->and(SeoPage::where('url', 'https://example.com/four/')->sole())->depth->toBe(4)->links_in->toBe(1);
    // A check that could not read everything says nothing about missing links, and does not call them solved.
    config(['studio.seo_pages' => 3]);
    runReport();
    expect(issue('orphan', '/lonely/')->status)->toBe('open');
});

it('repairs links and adds links to a forgotten page, after approval', function () {
    $owner = actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = [
        '/map.xml' => '<urlset><url><loc>https://example.com/lonely/</loc></url></urlset>', '/robots.txt' => 'Sitemap: https://example.com/map.xml',
        '/' => FakeWeb::html('Home of the boiler people', GOOD_DESCRIPTION, 'We also do radiator flushing in winter. '.LONG_TEXT, '<a href="https://example.com/boiler-repiar/">Repair</a><a href="https://example.com/boiler-repair/">Repair</a><a href=\'/menu-only/\'>x</a>'),
        '/boiler-repair/' => FakeWeb::html('Boiler repair at your home', GOOD_DESCRIPTION.' Repair.', LONG_TEXT), '/lonely/' => FakeWeb::html('Radiator flushing for homes', GOOD_DESCRIPTION.' Flushing.', 'Ee'),
    ];
    runReport();
    // No AI key is needed for this.
    Livewire::test(Index::class)->call('prepare', issue('orphan', '/lonely/')->id)->call('prepare', issue('link_broken', '/')->id);
    $orphan = issue('orphan', '/lonely/');
    $broken = issue('link_broken', '/');
    expect($orphan->proposal['edits'])->toBe([['on' => 'https://example.com/', 'to' => 'https://example.com/lonely/', 'text' => 'radiator flushing']])
        ->and($broken->proposal['edits'])->toEqual([['on' => 'https://example.com/', 'from' => 'https://example.com/boiler-repiar/', 'to' => 'https://example.com/boiler-repair/']])
        ->and($broken->proposal['notes'][0])->toContain('/menu-only/')
        ->and(FakeWeb::$pages['/'])->not->toContain('/lonely/');
    Livewire::test(Index::class)->call('show', 'approve')->assertSee('become a link to /lonely/')->call('approveShown');
    expect($orphan->fresh())->status->toBe('fixed')->approved_by->toBe($owner->id)->and($broken->fresh()->status)->toBe('fixed')
        ->and(FakeWeb::$pages['/'])->toContain('<a href="https://example.com/lonely/">radiator flushing</a>');
});

it('tells search engines who the company is, after approval', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', GOOD_DESCRIPTION, LONG_TEXT)];
    runReport();
    $issue = issue('schema', '/');
    expect(SeoWork::prepare($issue))->toBeFalse();
    Livewire::test(Tools::class)->set('company.name', '')->call('saveCompany')->assertHasErrors('company.name')
        ->set('company', ['type' => 'Plumber', 'name' => 'Boiler </script> People', 'phone' => '0113 1', 'city' => 'Leeds', 'country' => 'gb', 'profiles' => 'http://x'])->call('saveCompany')->assertHasErrors('company.profiles')
        ->set('company.phone', '0113 496 0000')->set('company.profiles', "https://facebook.com/boiler\nhttps://linkedin.com/company/b")->call('saveCompany')->assertHasNoErrors()
        ->set('url', 'https://example.com')->call('saveWebsite')->assertHasNoErrors();
    expect(auth()->user()->currentWorkspace->fresh()->seo['company']['country'])->toBe('GB');
    SeoWork::prepare($issue->fresh());
    $issue->refresh();
    expect($issue->proposal['after'])->toMatchArray(['@type' => 'Plumber', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Leeds', 'addressCountry' => 'GB']]);
    SeoWork::approve($issue, auth()->id(), SeoWork::mark($issue));
    expect($issue->fresh()->status)->toBe('fixed');
    actAs(member(auth()->user()->currentWorkspace, Role::Editor));
    Livewire::test(Tools::class)->call('saveCompany')->assertForbidden();
});

it('publishes structured data and links between pages', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => ''];
    $leeds = approvedPage('Leeds');
    $york = approvedPage('York');
    Livewire::test(Tools::class)->set('url', 'https://example.com')->set('related', true)->set('relatedTitle', 'Also of interest')->call('saveWebsite')->assertHasNoErrors();
    Livewire::test(Show::class, ['page' => $leeds])->call('publish');
    Livewire::test(Show::class, ['page' => $york])->call('publish');
    $sent = fn () => collect(FakeWeb::$calls)->filter(fn ($r) => str_ends_with($r->url(), '/v1/pages'))->values();
    expect($sent())->toHaveCount(2)->and($sent()[0]['html'])->not->toContain('Also of interest')->and($sent()[1]['html'])->toContain('<h2>Also of interest</h2>', 'href="https://example.com/boiler-repair-in-leeds/"')
        ->and($sent()[0]['schema'])->toMatchArray(['@type' => ['WebPage', 'FAQPage']])->and($sent()[0]['schema']['mainEntity'][0]['name'])->toBe('Q?');
    // At night the older page gets its link to the newer one, once. Its text stays the approved one.
    RefreshRelatedPages::dispatchSync($leeds->workspace_id);
    expect($sent())->toHaveCount(3)->and($sent()[2]['html'])->toContain('boiler-repair-in-york')->and($leeds->fresh())->revision->toBe(1)->live_revision->toBe(1);
    RefreshRelatedPages::dispatchSync($leeds->workspace_id);
    expect($sent())->toHaveCount(3);
    expect(PageHtml::document($leeds->fresh()->load('pageType', 'workspace'), $leeds->content, 'Co'))->toContain('application/ld+json');
});

it('brings the Google numbers of the whole website and compares them', function () {
    actAs(owner());
    $g = new GoogleConnection(['client_email' => 'a@b.co', 'private_key' => json_decode(keyFile(), true)['private_key'], 'property' => 'sc-domain:example.com']);
    $g->save();
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), '*/searchAnalytics/query' => function (Request $r) {
        $old = $r['endDate'] < now()->subDays(20)->format('Y-m-d');

        return Http::response(['rows' => match ($r['dimensions']) {
            ['date'] => [['keys' => ['2026-12-01'], 'clicks' => 5, 'impressions' => 50, 'position' => 3.2]],
            ['page'] => [['keys' => ['https://example.com/a'], 'clicks' => $old ? 40 : 10, 'impressions' => 100, 'position' => 4], ['keys' => ['https://example.com/a/'], 'clicks' => 0, 'impressions' => 100, 'position' => 8]],
            default => [['keys' => ['https://example.com/a', 'Boiler Leeds'], 'clicks' => $old ? 30 : 8, 'impressions' => 100, 'position' => $old ? 3 : 7]],
        }]);
    }]);
    SearchResults::update($g);
    SearchResults::update($g);
    expect(SearchRow::where('kind', 'page')->sole())->clicks->toBe(10)->impressions->toBe(200)->position->toBe(6.0)->prev_clicks->toBe(40)
        ->and(SearchRow::where('kind', 'term')->sole())->term->toBe('boiler leeds')->prev_position->toBe(3.0)
        ->and(SearchDay::sole()->clicks)->toBe(5)->and(Searches::losing()->sole()->term)->toBe('boiler leeds');
    Livewire::test(Keywords::class)->assertSee('boiler leeds')->call('track', 'Boiler Leeds')->call('show', 'tracked')->assertSee('boiler leeds')->set('add', "a one, b two\nc three")->call('track');
    expect(TrackedKeyword::count())->toBe(4)->and(TrackedKeyword::where('term', 'boiler leeds')->sole())->position->toBe(7.0)->source->toBe('google');
});

it('uses these numbers in the check', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', GOOD_DESCRIPTION, LONG_TEXT, '<a href="/a/">a</a><a href="/b/">b</a>'), '/a/' => FakeWeb::html('Page a about boilers', GOOD_DESCRIPTION.' a', 'x'), '/b/' => FakeWeb::html('Page b about boilers', GOOD_DESCRIPTION.' b', 'y')];
    row('page', '/a/', null, ['clicks' => 10, 'prev_clicks' => 40, 'impressions' => 90, 'position' => 6]);
    row('term', '/a/', 'boiler leeds', ['impressions' => 60, 'position' => 6]);
    row('term', '/b/', 'boiler leeds', ['impressions' => 50, 'position' => 12]);
    runReport();
    expect(issue('text', '/a/')->problems[0])->toMatchArray(['code' => 'decay'])->and(issue('cannibal', '/a/')->problems[0]['text'])->toContain('"boiler leeds"', '/b/')
        ->and(issue('orphan', '/a/')->problems[0]['code'])->toBe('few_links');
    foreach (['', '/searches', '/searches?tab=losing', '/searches?tab=gaps', '/plan', '/report', '/tools'] as $screen) {
        $this->get("/seo$screen")->assertOk();
    }
});

it('compares with competitors and plans pages from real searches only', function () {
    actAs(owner());
    site();
    ai();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of the boiler people', GOOD_DESCRIPTION, LONG_TEXT)];
    Livewire::test(Tools::class)->set('url', 'https://example.com')->set('competitors', 'not a domain')->call('saveWebsite')->assertHasErrors('competitors')->set('competitors', 'https://www.Rival.com/x')->call('saveWebsite')->assertHasNoErrors();
    SeoConnection::create(['tool' => 'semrush', 'api_key' => 'k']);
    FakeWeb::$tools = ['url=rival.com' => [['data' => [['keyword' => 'boiler cost', 'position' => 3, 'url' => 'https://rival.com/c', 'volume' => 700], ['keyword' => 'Boiler Leeds', 'position' => 2, 'url' => 'https://rival.com/l', 'volume' => 90]]]],
        'keywords/monthly' => [['data' => [['keyword' => 'boiler leeds', 'position' => 8, 'url' => 'https://example.com/', 'volume' => 90]]]], 'backlinks' => [['data' => []]]];
    runReport();
    expect(ToolKeyword::count())->toBe(3)->and(Searches::gaps()->pluck('term')->all())->toBe(['boiler cost']);
    $this->get('/seo/searches?tab=gaps')->assertSee('boiler cost')->assertSee('rival.com, place 3');

    FakeWeb::$ai = [['pages' => [
        ['title' => 'What a new boiler <b>costs</b>', 'action' => 'new', 'url' => null, 'searches' => ['boiler cost', 'invented search'], 'why' => 'x', 'sections' => ['A', ['bad']], 'questions' => 'no'],
        ['title' => 'Only invented', 'action' => 'new', 'searches' => ['nothing real']], ['title' => 'Bad address', 'action' => 'improve', 'url' => 'https://evil.com/', 'searches' => ['boiler cost']],
        ['title' => 'Home', 'action' => 'improve', 'url' => 'https://example.com', 'searches' => ['Boiler leeds']]]]];
    Livewire::test(Plan::class)->call('make')->assertSee('What a new boiler costs')->assertDontSee('invented');
    expect(SeoIdea::orderBy('id')->get(['title', 'action', 'url'])->toArray())->toBe([['title' => 'What a new boiler costs', 'action' => 'new', 'url' => null], ['title' => 'Home', 'action' => 'improve', 'url' => 'https://example.com/']])
        ->and(SeoIdea::orderBy('id')->first()->brief)->toMatchArray(['searches' => [['term' => 'boiler cost', 'volume' => 700, 'place' => null]], 'sections' => ['A'], 'questions' => []]);
    Livewire::test(Plan::class)->call('decide', SeoIdea::orderBy('id')->value('id'), 'done');
    FakeWeb::$ai = [['nonsense']];
    MakeSeoPlan::start(auth()->user()->currentWorkspace->id);
    expect(SeoIdea::count())->toBe(2);
    Livewire::test(Plan::class)->assertSee('no usable answer');

    // Another company sees none of it.
    $idea = SeoIdea::first()->id;
    actAs(owner('B'));
    expect(SeoIdea::count() + ToolKeyword::count() + SeoPage::count())->toBe(0);
    expect(fn () => Livewire::test(Plan::class)->call('decide', $idea, 'done'))->toThrow(ModelNotFoundException::class);
});
