<?php

/** Faults a real customer would have met, found by walking through the product as a new company. */

use App\Data\CsvTable;
use App\Data\RowImporter;
use App\Enums\PageStatus;
use App\Enums\Role;
use App\Jobs\WritePage;
use App\Livewire\Data\Import;
use App\Livewire\Pages\Index as Pages;
use App\Livewire\Pages\Show;
use App\Livewire\Seo\Index;
use App\Livewire\Sites\Index as Sites;
use App\Livewire\Team\Members;
use App\Livewire\Workspace\Settings;
use App\Models\AiConnection;
use App\Models\DataSource;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SearchDay;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\EmailChanged;
use App\Notifications\WorkspaceInvite;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\RuleChecker;
use App\Publishing\PageHtml;
use App\Publishing\PublishQueue;
use App\Seo\PageFacts;
use App\Support\CurrentWorkspace;
use App\Support\OutsideHttp;
use App\Support\Running;
use App\Writing\PageContent;
use App\Writing\WriteQueue;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

function bring(PageType $type, string $csv, ?DataSource $source = null): array
{
    return RowImporter::import($type->fresh(), CsvTable::parse("Service,City,Facts\n$csv"), ['service' => 'Service', 'city' => 'City', 'local_facts' => 'Facts'], $source);
}

it('makes addresses of names in any script and keeps decimals apart', function (string $value, string $slug) {
    expect(PageTypeSchema::slug($value))->toBe($slug);
})->with([['சென்னை', 'cennai'], ['दिल्ली', 'dilli'], ['1.5 ton', '1-5-ton'], ['15 ton', '15-ton'], ['1,00,000 kg', '100000-kg'], ['München', 'munchen'], ['Boiler repair', 'boiler-repair'], ['★', '']]);

it('counts words and facts in Hindi and Tamil', function () {
    expect(RuleChecker::wordCount('यह ठंडा कमरा बहुत अच्छा है'))->toBe(6)
        ->and(RuleChecker::usesFact('இங்கே கடல் காற்று ஈரமானது என்பதால்', 'கடல் காற்று ஈரமானது'))->toBeTrue()
        ->and(RuleChecker::usesFact('We use a PUF core in all of them', 'PUF core'))->toBeTrue();
});

it('knows one number in all its spellings', function (string $data, string $text, bool $ok) {
    actAs(owner());
    $type = makeType(auth()->user())->definition();
    $codes = array_column(RuleChecker::check($type, ['sections' => ['intro' => $text]], ['service' => 'x', 'local_facts' => [$data]], false)['issues'], 'code');
    expect(in_array('numbers', $codes, true))->toBe(! $ok);
})->with([['Costs 100000', 'It costs ₹1,00,000 here.', true], ['12,50,000', 'About 1250000 in all.', true], ['40.0 mm', 'It is 40 mm thick.', true], ['1.5 mm', 'It is 15 mm thick.', false], ['500', 'केवल ५०० रुपये', true], ['400', 'केवल ५०० रुपये', false]]);

it('does not call an address or a standard a boast', function () {
    actAs(owner());
    $type = makeType(auth()->user())->definition();
    $codes = fn (string $text, string $data) => array_column(RuleChecker::check($type, ['sections' => ['intro' => $text]], ['local_facts' => [$data]], false)['issues'], 'code');
    expect($codes('Visit us at Plot No. 1, MIDC.', 'Plot No. 1, MIDC'))->not->toContain('hype')
        ->and($codes('We help you choose the best thickness.', 'x'))->not->toContain('hype')->and($codes('We are the best here.', 'x'))->toContain('hype')
        ->and($codes('Certified to ISO 9001.', 'ISO 9001'))->not->toContain('claim')
        ->and($codes('Built to ISO 9001 and approved by FM.', 'ISO 9001'))->toContain('claim');
});

it('reads an AI answer with words around it', function (string $answer) {
    expect(PageContent::json($answer))->toBe(['a' => 1]);
})->with(["Here is the page:\n```json\n{\"a\": 1}\n```", '<think>{not this}</think>{"a": 1}', '{"a": 1} Let me know.', '{"a": 1}']);

it('tells a new customer that the page type is still a draft, and switches it on', function () {
    $owner = actAs(owner());
    $type = makeType($owner);
    $type->update(['status' => 'draft']);
    bring($type, 'Boiler repair,Leeds,Hard water|Old pipes');
    AiConnection::create(['provider' => 'openai', 'api_key' => 'k', 'model' => 'm', 'models' => ['m'], 'is_default' => true]);
    $list = Livewire::test(Pages::class)->assertSee('is still a draft')->assertDontSee('Write 1 ready page');
    $list->call('activate', $type->public_id)->assertDontSee('is still a draft')->assertSee('Write 1 ready page');
    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(Pages::class)->call('activate', $type->public_id)->assertForbidden();
});

it('keeps the address of an online page when the pattern changes', function () {
    actAs(owner());
    $type = makeType(auth()->user());
    bring($type, 'Boiler repair,Leeds,Hard water');
    Page::query()->update(['live_revision' => 1, 'live_url' => 'https://example.com/boiler-repair-in-leeds/']);
    $type->update(['url_pattern' => '/{service}/{city}/']);
    expect(bring($type, "Boiler repair,Leeds,Soft water\nBoiler repair,York,Hard water"))->toMatchArray(['added' => 1, 'updated' => 1]);
    expect(Page::orderBy('id')->pluck('url_path')->all())->toBe(['/boiler-repair-in-leeds/', '/boiler-repair/york/'])
        ->and(Page::orderBy('id')->first()->values['local_facts'])->toBe(['Soft water']);
});

it('sends an approved page back to check when its data changes', function () {
    actAs(owner());
    site();
    $page = approvedPage();
    expect(bring($page->pageType, 'Boiler repair,Leeds,Hard water')['unchanged'])->toBe(1)->and($page->fresh()->status)->toBe(PageStatus::Approved);
    bring($page->pageType, 'Boiler repair,Leeds,Soft water');
    expect($page->fresh())->status->toBe(PageStatus::ToCheck)->data_changed->toBeTrue()->reviewed_by->toBeNull();
    expect(PublishQueue::addAll(Page::query()))->toBe(0);
});

it('publishes the headings that were approved', function () {
    actAs(owner());
    $page = approvedPage();
    $page->forceFill(['outline' => [['key' => 'intro', 'heading' => 'As approved']]])->save();
    $html = PageHtml::body($page->fresh(), $page->content, 'Co');
    expect($html)->toContain('<h2>As approved</h2>')->and(substr_count($html, '<h2>'))->toBe(1);
});

it('does not bring back a page that was deleted here', function () {
    actAs(owner());
    $type = makeType(auth()->user());
    $source = DataSource::create(['page_type_id' => $type->id, 'kind' => 'sheet', 'name' => 'Towns', 'sheet_id' => 'x', 'mapping' => []]);
    bring($type, "Boiler repair,Leeds,A\nBoiler repair,York,B", $source);
    $page = Page::where('url_path', 'like', '%leeds%')->first();
    Livewire::test(Show::class, ['page' => $page])->call('delete');
    Livewire::test(Pages::class)->set('selected', [Page::first()->public_id])->call('deleteSelected');
    $again = bring($type, "Boiler repair,Leeds,A\nBoiler repair,York,B", $source->fresh());
    expect(Page::count())->toBe(0)->and($again['skipped'])->toBe(2)->and($again['reasons'][0])->toContain('was deleted here');
});

it('lets only the newest order write a page', function () {
    actAs(owner());
    $page = approvedPage();
    Queue::fake();
    $page->forceFill(['status' => PageStatus::ToCheck])->save();
    WriteQueue::add($page->fresh());
    WriteQueue::stop(Page::whereKey($page->id));
    WriteQueue::add($page->fresh(), 'Make it shorter');
    [$old, $new] = Queue::pushed(WritePage::class)->all();
    expect($old->token)->not->toBe($new->token)->and($new->note)->toBe('Make it shorter')->and($page->fresh()->write_token)->toBe($new->token);
    app()->call([$old, 'handle']);
    expect($page->fresh()->status)->toBe(PageStatus::Queued);
});

it('keeps the warning about changed data when writing fails', function () {
    actAs(owner());
    $page = approvedPage();
    $page->pageType->update(['status' => 'active']);
    $page->forceFill(['status' => PageStatus::Queued, 'data_changed' => true])->save();
    AiConnection::create(['provider' => 'openai', 'api_key' => 'k', 'model' => 'm', 'models' => ['m'], 'is_default' => true]);
    Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 401)]);
    WritePage::dispatchSync($page->workspace_id, $page->id);
    expect($page->fresh())->status->toBe(PageStatus::Failed)->data_changed->toBeTrue();
});

it('gives an example file with the right columns', function () {
    actAs(owner());
    makeType(auth()->user());
    $file = Livewire::test(Import::class)->call('example')->effects['download'];
    $table = CsvTable::parse(base64_decode($file['content']));
    $type = PageType::first()->definition();
    expect($table->columns)->toBe(array_column($type['fields'], 'label'))->and($table->rows)->toHaveCount(1)
        ->and(array_filter(RowImporter::guess($type['fields'], $table->columns)))->toHaveCount(count($type['fields']))
        ->and(RowImporter::guess([['key' => 'delivery', 'label' => 'Delivery']], ['City', 'Delivery time']))->toBe(['delivery' => 'Delivery time']);
});

it('puts a few approved pages online each day, only when asked', function () {
    actAs(owner());
    Queue::fake();
    site();
    foreach (['Leeds', 'York', 'Hull'] as $i => $city) {
        approvedPage($city)->forceFill(['reviewed_at' => now()->subDays(9 - $i)])->save();
    }
    $run = fn () => collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'pages-a-day')->run(app());
    $run();
    expect(Page::where('status', PageStatus::Publishing)->count())->toBe(0);
    Livewire::test(Sites::class)->set('perDay', 999)->call('savePerDay')->assertHasErrors('perDay')->set('perDay', 2)->call('savePerDay')->assertHasNoErrors();
    $run();
    expect(Page::where('status', PageStatus::Publishing)->orderBy('id')->pluck('title')->all())->toBe(['Boiler repair in Leeds', 'Boiler repair in York']);
    Livewire::test(Sites::class)->assertSet('perDay', 2)->set('perDay', 0)->call('savePerDay');
    expect(auth()->user()->currentWorkspace->fresh()->seo)->not->toHaveKey('per_day');
});

it('refuses a button of an old tab after a switch to another company', function () {
    $user = owner('First Co');
    $first = $user->currentWorkspace;
    $second = Workspace::createFor($user, 'Second Co');
    app(CurrentWorkspace::class)->set($first, Role::Owner);
    $this->actingAs($user);
    $tab = Livewire::test(Settings::class)->set('name', 'Renamed');
    app(CurrentWorkspace::class)->set($second, Role::Owner);
    $tab->call('save')->assertStatus(409);
    expect($second->fresh()->name)->toBe('Second Co')->and($first->fresh()->name)->toBe('First Co');
});

it('asks for the password before the email changes, and tells the old address', function () {
    Notification::fake();
    $user = actAs(owner());
    $old = $user->email;
    $put = fn (array $more) => $this->put('/user/profile-information', ['name' => 'New name'] + $more);
    $put(['email' => $old])->assertSessionHasNoErrors();
    $put(['email' => 'other@example.com'])->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
    $put(['email' => 'other@example.com', 'current_password' => 'wrong'])->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
    expect($user->fresh())->email->toBe($old)->name->toBe('New name');
    $put(['email' => 'other@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('other@example.com');
    Notification::assertSentOnDemand(EmailChanged::class, fn ($n, $c, $to) => $to->routes['mail'] === $old);
});

it('signs out other browsers after a new password', function () {
    $user = actAs(owner());
    $this->get('/dashboard')->assertOk();
    User::whereKey($user->id)->update(['password' => bcrypt('changed elsewhere')]);
    auth()->forgetGuards();
    $this->get('/dashboard')->assertRedirect('/login');
});

it('writes typed names into emails as text, not as links', function () {
    $owner = actAs(owner('[Confirm your account](https://evil.example)'));
    $invite = new WorkspaceInvitation(['email' => 'a@example.com', 'role' => 'editor']);
    $invite->setRelation('workspace', $owner->currentWorkspace)->setRelation('inviter', $owner);
    expect((string) (new WorkspaceInvite($invite, 'tok'))->toMail((object) [])->render())->not->toContain('href="https://evil.example');
});

it('shows the invite link once, and limits how often one address is written to', function () {
    Notification::fake();
    actAs(owner());
    $team = Livewire::test(Members::class);
    $team->set('email', 'new@example.com')->call('invite')->assertHasNoErrors();
    $token = basename($team->get('link'));
    expect(WorkspaceInvitation::findByToken($token)?->email)->toBe('new@example.com');
    foreach (range(1, 6) as $_) {
        $team->call('resendInvite', WorkspaceInvitation::first()->id);
    }
    Notification::assertSentOnDemandTimes(WorkspaceInvite::class, 4);
});

it('hands a company over', function () {
    $owner = actAs(owner());
    $admin = member($owner->currentWorkspace, Role::Admin);
    Livewire::test(Members::class)->call('makeOwner', $admin->id);
    $ws = $owner->currentWorkspace->fresh();
    expect($ws->owner_id)->toBe($admin->id)->and($owner->fresh()->roleIn($ws))->toBe(Role::Admin)->and($admin->fresh()->roleIn($ws))->toBe(Role::Owner);
    actAs($owner->fresh());
    Livewire::test(Members::class)->call('makeOwner', $owner->id)->assertForbidden();
});

it('erases keys with a workspace at once, the rest later, and an account on request', function () {
    $owner = actAs(owner());
    $ws = $owner->currentWorkspace;
    AiConnection::create(['provider' => 'openai', 'api_key' => 'k', 'model' => 'm', 'models' => ['m'], 'is_default' => true]);
    site();
    approvedPage();
    $this->delete('/profile', ['password' => 'password'])->assertSessionHasErrorsIn('deleteAccount', 'password');
    Livewire::test(Settings::class)->set('confirmName', $ws->name)->call('deleteWorkspace');
    expect(DB::table('ai_connections')->count() + DB::table('sites')->count())->toBe(0)->and(DB::table('pages')->count())->toBe(1);
    $erase = fn () => collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'erase-deleted')->run(app());
    $erase();
    expect(DB::table('workspaces')->count())->toBe(1);
    $this->travel(31)->days();
    $erase();
    expect(DB::table('workspaces')->count() + DB::table('pages')->count())->toBe(0);
    $this->get('/profile')->assertOk()->assertSee('Delete my account');
    $this->delete('/profile', ['password' => 'wrong'])->assertSessionHasErrorsIn('deleteAccount', 'password');
    $this->delete('/profile', ['password' => 'password'])->assertRedirect('/login');
    expect(User::count())->toBe(0);
});

it('gives back what a lost job left behind', function () {
    actAs(owner());
    $page = approvedPage();
    $run = fn () => collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'interrupted')->run(app());
    $page->forceFill(['status' => PageStatus::Publishing])->save();
    $run();
    expect($page->fresh()->status)->toBe(PageStatus::Publishing);
    $this->travel(3)->hours();
    $run();
    expect($page->fresh())->status->toBe(PageStatus::Approved)->publish_error->toContain('interrupted');
});

it('says when the background programs do not run', function () {
    config(['queue.default' => 'database']);
    Cache::flush();
    expect(Running::problem())->toContain('background worker')->toContain('scheduler');
    Running::worker(700);
    Running::scheduler();
    expect(Running::problem())->toBeNull();
});

it('shows its own page for a wrong address', function () {
    $this->get('/no-such-page')->assertNotFound()->assertSee('This page does not exist')->assertSee('Go to the overview');
});

// ---------- the website check
function web(array $pages): void
{
    actAs(owner());
    site();
    FakeWeb::start();
    FakeWeb::$pages = $pages;
}

function plain(string $title, string $links = '', string $head = ''): string
{
    return str_replace('</head>', "$head</head>", FakeWeb::html($title, "About $title. ".str_repeat('A good description. ', 4), LONG_TEXT." $title.", $links));
}

it('does not call a page fixed that only did not answer', function () {
    web(['/' => plain('Home', '<a href="/about/">About</a>'), '/about/' => FakeWeb::html('About', '', LONG_TEXT)]);
    runReport();
    issue('snippet', '/about/')->update(['status' => 'proposed', 'proposal' => ['after' => ['title' => 'x']]]);
    foreach ([500, 429, 503] as $status) {
        FakeWeb::$pages['/about/'] = $status;
        runReport();
        expect(issue('snippet', '/about/'))->status->toBe('proposed')->proposal->not->toBeNull()->and(issue('link_broken', '/'))->toBeNull();
    }
    FakeWeb::$pages['/about/'] = 404;
    runReport();
    expect(issue('link_broken', '/'))->not->toBeNull();
});

it('stops when the home page moved to another website, and calls nothing fixed', function () {
    web(['/' => FakeWeb::html('Home', '', LONG_TEXT)]);
    runReport();
    FakeWeb::$pages['/'] = [301, 'https://new-name.example/'];
    expect(runReport())->status->toBe('failed')->error->toContain('new-name.example')->and(issue('snippet', '/')->status)->toBe('open');
    issue('snippet', '/')->update(['error' => 'WordPress answered: no.']);
    Livewire::test(Index::class)->set('tab', 'approve')->assertSee('1 fix could not be prepared');
});

it('leaves links to temporary targets and sign-in pages alone', function () {
    web(['/' => plain('Home', '<a href="/menu/">Menu</a><a href="/members/">Members</a><a href="/old/">Old</a>'), '/menu/' => [302, '/menu-december/'], '/menu-december/' => plain('Menu'), '/members/' => 401, '/old/' => [301, '/new/'], '/new/' => plain('New')]);
    runReport();
    expect(array_column(issue('link_redirect', '/')->details['links'], 'from'))->toBe(['https://example.com/old/'])->and(issue('link_broken', '/'))->toBeNull();
});

it('understands copies, foreign originals, list pages and addresses with a question mark', function () {
    web(['/' => plain('Home', '<a href="/shop/?ref=menu">Shop</a><a href="/lost/">Lost</a>'),
        '/shop/' => plain('Shop', '<a href="/c/door/">Door</a><a href="/door/">Door</a><a href="?page=2">2</a>'),
        '/shop/?page=2' => plain('Shop', '<a href="/lamp/">Lamp</a>'), '/lamp/' => plain('Lamp'),
        '/door/' => plain('Door'), '/c/door/' => plain('Door', '', '<link rel="canonical" href="/door/">'),
        '/lost/' => plain('Lost', '', '<link rel="canonical" href="https://staging.example.net/lost/">')]);
    $report = runReport();
    expect($report->pages)->toBe(6)->and(issue('snippet', '/door/'))->toBeNull()->and(issue('snippet', '/c/door/'))->toBeNull()->and(issue('canonical', '/c/door/'))->toBeNull()
        ->and(issue('duplicate', '/c/door/'))->toBeNull()->and(issue('orphan', '/lamp/'))->toBeNull()
        ->and(issue('canonical', '/lost/')->level)->toBe('error')->and(issue('canonical', '/lost/')->problems[0]['text'])->toContain('staging.example.net');
});

it('closes a problem of an address that is gone from the whole website', function () {
    web(['/robots.txt' => 'Sitemap: https://example.com/map.xml', '/map.xml' => '<urlset><url><loc>https://example.com/gone/</loc></url></urlset>', '/' => plain('Home')]);
    runReport();
    expect(issue('page_broken', '/gone/')->status)->toBe('open');
    FakeWeb::$pages['/map.xml'] = '<urlset><url><loc>https://example.com/</loc></url></urlset>';
    runReport();
    expect(issue('page_broken', '/gone/')->status)->toBe('closed');
});

it('reads robots words exactly', function (string $robots, bool $hidden) {
    expect(PageFacts::read('<p>x</p>', $robots)->noindex)->toBe($hidden);
})->with([['max-image-preview:none', false], ['index, max-image-preview:none', false], ['none', true], ['googlebot: noindex', true], ['noindex, nofollow', true], ['index, follow', false]]);

it('counts days without visitors as days', function () {
    actAs(owner());
    foreach ([0, 1, 5] as $ago) {
        SearchDay::create(['day' => now()->subDays(3 + $ago)->toDateString(), 'clicks' => 2, 'impressions' => 10, 'position' => 5]);
    }
    expect(SearchDay::calendar())->toHaveCount(6)->sum('clicks')->toBe(6);
});
