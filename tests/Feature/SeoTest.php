<?php

use App\Enums\PageStatus;
use App\Enums\Role;
use App\Jobs\SeoFixJob;
use App\Livewire\Pages\Show;
use App\Livewire\Seo\Index;
use App\Livewire\Seo\Tools;
use App\Models\Page;
use App\Models\SeoConnection;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Models\Workspace;
use App\Notifications\SeoFixesReady;
use App\Seo\Crawler;
use App\Seo\PageFacts;
use App\Seo\SeoWork;
use App\Support\OutsideHttp;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

it('reads what a search engine reads', function () {
    $f = PageFacts::read('<html><head><title> Größe &amp; Co </title><META NAME="robots" content="index, NOINDEX"><link rel="canonical" href="/x"></head><body><header>Menu words</header><svg><title>icon</title></svg><h1>A</h1><p>One</p><p>two</p><img src=a><img src=b alt=""><script>no()</script><a href="/b">b</a></body></html>');
    expect($f)->title->toBe('Größe & Co')->noindex->toBeTrue()->canonical->toBe('/x')->h1->toBe(1)->imagesWithoutAlt->toBe(1)->links->toBe(['/b'])->text->toBe('A One two b')
        ->and(PageFacts::read('')->words)->toBe(0)
        ->and(PageFacts::read('<p>x</p>', 'noindex')->noindex)->toBeTrue();
});

it('stays on the website', function () {
    $c = new Crawler('https://www.example.com');
    $at = 'https://example.com/a/b';
    foreach (['/x#y' => 'https://example.com/x', 'c' => 'https://example.com/a/c', '../c' => 'https://example.com/c', 'https://WWW.example.com/z' => 'https://www.example.com/z',
        'https://evil.com/' => null, '//evil.com/x' => null, 'javascript:alert(1)' => null, 'mailto:a@example.com' => null, '/x?y=1' => 'https://example.com/x', 'https://example.com:8080/' => null, 'https://u@example.com/' => null, '#a' => null] as $link => $is) {
        expect($c->absolute($link, $at))->toBe($is, $link);
    }
    expect(Crawler::isPage('https://e.com/a.pdf'))->toBeFalse()->and(Crawler::isPage('https://e.com/wp-admin/x'))->toBeFalse()->and(Crawler::isPage('https://e.com/about.html'))->toBeTrue();
});

it('finds the problems of a whole website, once each', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = [
        '/robots.txt' => 'Sitemap: https://example.com/map.xml',
        '/map.xml' => '<urlset><url><loc>https://example.com/</loc></url><url><loc>https://example.com/gone/</loc></url><url><loc>https://example.com/hidden/</loc></url></urlset>',
        '/' => FakeWeb::html('Home of the boiler people', str_repeat('A good description. ', 5), LONG_TEXT, '<a href="/about/">About</a><a href="/missing/">x</a><a href="https://other.com/">y</a>'),
        '/about/' => FakeWeb::html('Home of the boiler people', '', LONG_TEXT, '<h1>Two</h1><img src=x>'),
        '/hidden/' => '<html><head><title>Hidden page here</title><meta name="robots" content="noindex"></head><body>x</body></html>',
    ];
    $report = runReport();
    expect($report)->status->toBe('done')->pages->toBe(3)->good_pages->toBe(0)->is_complete->toBeTrue();
    expect(array_column(issue('snippet', '/about/')->problems, 'code'))->toBe(['title_same', 'description_missing'])
        ->and(issue('h1', '/about/')->level)->toBe('notice')->and(issue('images', '/about/'))->not->toBeNull()
        ->and(issue('page_broken', '/gone/')->level)->toBe('error')->and(issue('noindex', '/hidden/')->level)->toBe('error')
        ->and(issue('link_broken', '/')->problems[0]['text'])->toContain('/missing/')
        ->and(issue('page_broken', '/missing/'))->toBeNull();
    $count = SeoIssue::count();

    // Again: the same rows. One was repaired by hand, one is left alone.
    FakeWeb::$pages['/gone/'] = FakeWeb::html('Back again on the site', str_repeat('Another description. ', 5), LONG_TEXT);
    issue('images', '/about/')->update(['status' => 'ignored']);
    runReport();
    expect(SeoIssue::count())->toBe($count + 1)->and(issue('orphan', '/gone/'))->not->toBeNull()->and(issue('page_broken', '/gone/')->status)->toBe('fixed')->and(issue('images', '/about/')->status)->toBe('ignored');
    // And broken once more.
    FakeWeb::$pages['/gone/'] = 500;
    runReport();
    expect(issue('page_broken', '/gone/')->status)->toBe('open');

    $this->get('/seo')->assertOk()->assertSee('Search title and description')->assertSee('Page does not open');
    $csv = Livewire::test(Index::class)->call('download');
    expect($csv->effects['download']['name'])->toContain('seo-report');
});

it('says so when the website cannot be read', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    expect(runReport())->status->toBe('failed')->error->toContain('could not be opened');
    $this->get('/seo')->assertSee('did not finish');
});

it('fixes an older WordPress page: AI, approval, online, proven, and back', function () {
    $owner = actAs(owner());
    site();
    ai();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home', str_repeat('A good description. ', 5), LONG_TEXT, '<a href="/repair/">r</a>'), '/repair/' => FakeWeb::html('Repair', '', LONG_TEXT)];
    runReport();
    $issue = issue('snippet', '/repair/');
    $good = ['title' => 'Boiler repair in Leeds and York', 'description' => 'We repair boilers in Leeds and York on weekdays. A visit takes about one hour and you get the price before we start.'];
    // The first answer invents a number, the second is too short.
    FakeWeb::$ai = [['description' => str_replace('about one hour', '45 minutes', $good['description'])] + $good, ['title' => 'Hi'] + $good, $good];

    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(Index::class)->call('prepare', $issue->id);
    expect($issue->fresh())->status->toBe('proposed')->proposal->toMatchArray(['before' => ['title' => 'Repair', 'description' => ''], 'after' => $good]);
    $asked = collect(FakeWeb::$calls)->filter(fn ($r) => str_contains($r->url(), 'openai'))->map(fn ($r) => $r->body());
    expect($asked->last())->toContain('write 30 to 60')->and($asked->implode(''))->toContain('not in the page text: 45');
    expect(FakeWeb::$pages['/repair/'])->toContain('<title>Repair</title>'); // nothing online yet
    Livewire::test(Index::class)->assertDontSee('Approve and put online')->call('approve', $issue->id)->assertForbidden();

    actAs($owner);
    $screen = Livewire::test(Index::class)->assertSet('tab', 'approve')->assertSee($good['title']);
    $screen->call('approve', $issue->id);
    expect($issue->fresh())->status->toBe('fixed')->approved_by->toBe($owner->id)->verified_at->not->toBeNull()->and(FakeWeb::$pages['/repair/'])->toContain($good['title']);
    $screen->call('show', 'done')->assertSee('Fixed and checked');

    $screen->call('undo', $issue->id);
    expect($issue->fresh()->status)->toBe('ignored')->and(end(FakeWeb::$calls)['title'])->toBe('');
});

it('does not ask the AI about a page that WordPress cannot change', function () {
    actAs(owner());
    site();
    ai();
    FakeWeb::start();
    FakeWeb::$pages['/author/x/'] = FakeWeb::html('X', '', LONG_TEXT);
    $issue = SeoIssue::create(['kind' => 'snippet', 'fingerprint' => 'a', 'url' => 'https://example.com/author/x/', 'level' => 'warning', 'problems' => [], 'status' => 'open']);
    SeoWork::prepare($issue);
    expect($issue->fresh())->status->toBe('open')->error->toContain('not a single page or post')
        ->and(collect(FakeWeb::$calls)->filter(fn ($r) => str_contains($r->url(), 'openai')))->toBeEmpty();
});

it('does not approve a fix that changed after it was shown', function () {
    $owner = actAs(owner());
    site();
    $issue = SeoIssue::create(['kind' => 'snippet', 'fingerprint' => 'a', 'url' => 'https://example.com/x/', 'level' => 'warning', 'problems' => [], 'status' => 'proposed', 'proposal' => ['before' => ['title' => 'A', 'description' => 'B'], 'after' => ['title' => 'C', 'description' => 'D'], 'notes' => []]]);
    $seen = SeoWork::mark($issue);
    $issue->update(['proposal' => ['after' => ['title' => 'Other', 'description' => 'D']] + $issue->proposal]);
    expect(SeoWork::approve($issue->fresh(), $owner->id, $seen))->toBeFalse()->and($issue->fresh()->status)->toBe('proposed');
});

it('tells when the live page does not show the change', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages['/x/'] = FakeWeb::html('Old title', 'Old', LONG_TEXT);
    $issue = SeoIssue::create(['kind' => 'snippet', 'fingerprint' => 'a', 'url' => 'https://example.com/x/', 'level' => 'warning', 'problems' => [], 'status' => 'checking', 'proposal' => ['before' => [], 'after' => ['title' => 'New title', 'description' => 'D'], 'notes' => []]]);
    $job = (new SeoFixJob($issue->workspace_id, $issue->id, 'verify'))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    $job->assertReleased(15);
    expect($issue->fresh())->status->toBe('checking')->error->toContain('Old title');
    $job->job->attempts = 7;
    app()->call([$job, 'handle']);
    expect($issue->fresh())->status->toBe('proposed')->error->toContain('A cache on the website');
});

it('improves the text of a page made here and then watches its place in Google', function () {
    $owner = actAs(owner());
    site();
    ai();
    FakeWeb::start();
    $page = approvedPage();
    $page->pageType->update(['status' => 'active']);
    Livewire::test(Show::class, ['page' => $page])->call('publish');
    Page::whereKey($page->id)->update(['impressions' => 80, 'clicks' => 1, 'position' => 14, 'queries' => json_encode([['q' => 'boiler repair leeds', 'clicks' => 1, 'impressions' => 80, 'position' => 14]])]);
    FakeWeb::$pages['/'] = FakeWeb::html('Home of us', str_repeat('A good description. ', 5), LONG_TEXT);
    runReport();
    $issue = issue('text', '/boiler-repair-in-leeds/');
    expect(array_column($issue->problems, 'code'))->toBe(['thin', 'page_two'])->and($issue->page_id)->toBe($page->id);

    $new = ['meta_title' => 'Changed', 'meta_description' => 'Changed', 'sections' => ['intro' => "Boiler repair in Leeds with hard water in mind.\n\nHard water leaves scale.", 'process' => ['You call', 'We come'], 'faqs' => [['q' => 'Why?', 'a' => 'Hard water.']]]];
    FakeWeb::$ai = array_fill(0, 3, $new);
    SeoWork::prepare($issue);
    $issue->refresh();
    expect($issue->status)->toBe('proposed', (string) $issue->error)->and($page->fresh()->revision)->toBe(1);
    Livewire::test(Index::class)->assertSee('Hard water leaves scale')->call('approveShown');
    $page->refresh();
    expect($page)->status->toBe(PageStatus::Live)->live_revision->toBe(2)->reviewed_by->toBe($owner->id)
        ->and($page->content['meta_title'])->toBe('Meta & title')->and(FakeWeb::$pages['/boiler-repair-in-leeds/'])->toContain('leaves scale');
    expect($issue->fresh())->status->toBe('watching')->result->toMatchArray(['google_before' => ['position' => 14, 'clicks' => 1, 'impressions' => 80]]);

    // A week later it is better, but still thin and on page 2: keep watching. Later it is on page 1: solved.
    $issue->fresh()->update(['problems' => [['code' => 'page_two', 'text' => 'x']]]);
    FakeWeb::$pages['/boiler-repair-in-leeds/'] = str_replace('</main>', '<p>'.str_repeat('word ', 250).'</p></main>', FakeWeb::$pages['/boiler-repair-in-leeds/']);
    Page::whereKey($page->id)->update(['position' => 11]);
    runReport();
    expect($issue->fresh())->status->toBe('watching')->and((float) $issue->fresh()->result['now']['position'])->toBe(11.0);
    Livewire::test(Index::class)->call('show', 'done')->assertSee('Place 14 before the change, 11 now');
    Page::whereKey($page->id)->update(['position' => 6]);
    runReport();
    expect($issue->fresh()->status)->toBe('fixed');
});

it('keeps a fix back when the page was changed after the AI wrote it', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    $page = approvedPage();
    Livewire::test(Show::class, ['page' => $page])->call('publish');
    $issue = SeoIssue::create(['kind' => 'snippet', 'fingerprint' => 'a', 'page_id' => $page->id, 'url' => 'https://example.com/boiler-repair-in-leeds/', 'level' => 'warning', 'problems' => [], 'status' => 'proposed', 'proposal' => ['before' => ['title' => 'Something older', 'description' => 'B'], 'after' => ['title' => 'C', 'description' => 'D'], 'notes' => []]]);
    SeoWork::approve($issue, auth()->id(), SeoWork::mark($issue));
    expect($issue->fresh())->status->toBe('proposed')->error->toContain('changed after')->and($page->fresh()->revision)->toBe(1);
});

it('connects Semrush and Ahrefs and brings their numbers together', function () {
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home of us', str_repeat('A good description. ', 5), LONG_TEXT)];
    FakeWeb::$tools = ['meta/countries' => [['error' => ['message' => 'Unauthorized']], 401]];
    $form = Livewire::test(Tools::class)->set('key', 'wrong-key')->call('connect')->assertHasErrors('key')->assertSee('Semrush refused the key');
    expect(SeoConnection::count())->toBe(0);
    FakeWeb::$tools = [
        'meta/countries' => [['data' => []]], 'keywords/monthly' => [['data' => [['keyword' => 'boiler leeds', 'position' => 8, 'url' => 'https://example.com/', 'volume' => 900], ['keyword' => 'us', 'position' => 1, 'url' => 'https://example.com/', 'volume' => 10]]]],
        'backlinks/v1/overview' => [['data' => ['score' => 31, 'backlinks_count' => 500, 'domains_count' => 40]]],
        'site-audit/v1/campaigns/5/issues' => [['data' => [['issue_type' => 'HTTP_4XX', 'severity' => 'ERROR', 'total_issues_count' => 2, 'issues_preview' => [['source_url' => 'https://example.com/a']]]]]],
        'site-audit/v1/campaigns' => [['data' => [['campaign_id' => 5, 'domain' => 'www.example.com', 'last_success_audit_report_id' => 'x']]]],
        'limits-and-usage' => [['limits_and_usage' => []]], 'organic-keywords' => [['error' => 'API units limit reached.'], 403],
    ];
    $form->set('key', 'good-key-1')->set('withAudit', true)->call('connect')->assertHasNoErrors();
    $form->set('tool', 'ahrefs')->set('withAudit', false)->set('key', 'good-key-2')->call('connect')->assertHasNoErrors();
    expect(DB::table('seo_connections')->value('api_key'))->not->toContain('good-key');

    $report = runReport();
    expect($report->status)->toBe('done')->and($report->tools)->toEqual(['semrush' => ['authority' => 31, 'links' => 500, 'domains' => 40, 'keywords' => 2, 'top3' => 1]])
        ->and(issue('text', '/')->problems[0]['text'])->toContain('"boiler leeds" (place 8, 900 searches a month)')
        ->and(SeoIssue::where('kind', 'audit')->sole()->problems[0]['text'])->toBe('Semrush: Http 4xx, 2 times.')
        ->and(SeoConnection::where('tool', 'ahrefs')->value('last_error'))->toContain('API units limit reached');
    // The home page was not made here, so its text is advice only.
    $this->get('/seo')->assertSee('Semrush authority')->assertSee('Use facts only you have');
    expect(SeoWork::prepare(issue('text', '/')))->toBeFalse();
});

it('reads Ahrefs in its own format', function () {
    actAs(owner());
    FakeWeb::start();
    FakeWeb::$tools = ['organic-keywords' => [['keywords' => [['keyword' => 'a', 'best_position' => 5, 'best_position_url' => 'https://example.com/a', 'volume' => 50, 'sum_traffic' => 3], ['keyword' => 'b', 'best_position' => 44, 'best_position_url' => null, 'volume' => null]]]],
        'domain-rating' => [['domain_rating' => ['domain_rating' => 22.4, 'ahrefs_rank' => 1]]], 'backlinks-stats' => [['metrics' => ['live' => 9, 'live_refdomains' => 3]]],
        'site-audit/projects' => [['healthscores' => [['project_id' => '12', 'target_url' => 'example.com/', 'status' => 'Completed']]]], 'site-audit/issues' => [['issues' => [['issue_id' => 'z', 'name' => 'Slow page', 'importance' => 'Warning', 'crawled' => 4]]]],
        'page-explorer' => [['pages' => [['url' => 'https://example.com/a']]]]];
    $c = new SeoConnection(['tool' => 'ahrefs', 'api_key' => 'k']);
    expect($c->client()->keywords('example.com'))->toBe([['keyword' => 'a', 'position' => 5, 'url' => 'https://example.com/a', 'volume' => 50]])
        ->and($c->client()->links('example.com'))->toBe(['authority' => 22, 'links' => 9, 'domains' => 3])
        ->and($c->client()->audit('example.com'))->toBe([['name' => 'Slow page', 'level' => 'warning', 'count' => 4, 'urls' => ['https://example.com/a']]]);
});

it('prepares fixes every week and tells the owner', function () {
    Notification::fake();
    $owner = actAs(owner());
    site();
    ai();
    FakeWeb::start();
    FakeWeb::$pages = ['/' => FakeWeb::html('Home', '', LONG_TEXT)];
    FakeWeb::$ai = [['summary' => 'One page needs a description.'], ['title' => 'Boiler repair in Leeds and York', 'description' => 'We repair boilers in Leeds and York on weekdays. A visit takes about one hour and you get the price before we start.']];
    SeoWork::start(weekly: true);
    expect(SeoReport::sole()->summary)->toBe('One page needs a description.')->and(SeoIssue::where('kind', 'snippet')->sole()->status)->toBe('proposed');
    Notification::assertSentTo($owner, SeoFixesReady::class);
    expect(FakeWeb::$pages['/'])->toContain('<title>Home</title>');
});

it('keeps the SEO work of companies apart and settings to managers', function () {
    $a = actAs(owner('A'));
    site();
    $issue = SeoIssue::create(['kind' => 'h1', 'fingerprint' => 'a', 'url' => 'https://example.com/x/', 'level' => 'warning', 'problems' => [], 'status' => 'open']);
    actAs(member($a->currentWorkspace, Role::Editor));
    Livewire::test(Tools::class)->call('connect')->assertForbidden();
    Livewire::test(Tools::class)->call('saveWebsite')->assertForbidden();
    actAs(member($a->currentWorkspace, Role::Viewer));
    Livewire::test(Index::class)->call('check')->assertForbidden();
    actAs(owner('B'));
    expect(fn () => Livewire::test(Index::class)->call('ignore', $issue->id))->toThrow(ModelNotFoundException::class);
    $this->get('/seo')->assertSee('First say which website to check');
    Livewire::test(Tools::class)->set('url', 'ftp://x')->call('saveWebsite')->assertHasErrors('url')->set('url', 'https://b.example.com/')->set('weekly', true)->call('saveWebsite')->assertHasNoErrors();
    expect(Workspace::where('seo->weekly', true)->sole()->name)->toBe('B');
});
