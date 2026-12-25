<?php

use App\Data\RowData;
use App\Enums\PageStatus;
use App\Enums\Role;
use App\Jobs\WritePage;
use App\Livewire\Pages\Index;
use App\Livewire\Pages\Show;
use App\Livewire\Settings\AiKeys;
use App\Models\AiConnection;
use App\Models\Page;
use App\Models\PageComment;
use App\Models\PageType;
use App\Models\PageVersion;
use App\Writing\PageContent;
use App\Writing\Similarity;
use App\Writing\WriteQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** A small active page type: one text section, one list, one FAQ. */
function smallType(): PageType
{
    $type = makeType(auth()->user());
    $type->forceFill([
        'status' => 'active',
        'sections' => [
            ['key' => 'intro', 'heading' => 'About {city}', 'kind' => 'text', 'instructions' => '', 'min_words' => 0, 'max_words' => 0, 'items' => 0],
            ['key' => 'steps', 'heading' => 'Steps', 'kind' => 'list', 'instructions' => '', 'min_words' => 0, 'max_words' => 0, 'items' => 1],
            ['key' => 'faqs', 'heading' => 'Questions', 'kind' => 'faq', 'instructions' => '', 'min_words' => 0, 'max_words' => 0, 'items' => 1],
        ],
        'rules' => array_merge($type->rules, ['min_words' => 0, 'facts_required' => 0, 'faq_answer_min_words' => 0, 'similarity_flag' => 50, 'keyword_placed' => false, 'about_field' => '']),
    ])->save();

    return $type;
}

function addPage(PageType $type, string $city = 'Leeds'): Page
{
    $values = ['service' => 'Boiler repair', 'city' => $city, 'local_facts' => ["Water in $city is hard"]];
    $page = new Page(['page_type_id' => $type->id, 'values' => $values, 'problems' => []] + RowData::identity($type->definition(), $values, 'Co'));
    $page->save();

    return $page->fresh();
}

function addKey(): AiConnection
{
    return AiConnection::create(['provider' => 'openai', 'api_key' => 'sk-test-key-1234567890', 'model' => 'gpt-test', 'models' => ['gpt-test'], 'is_default' => true]);
}

function answer(string $intro): array
{
    return ['choices' => [['message' => ['content' => json_encode(['meta_title' => 'Title', 'meta_description' => 'Description', 'sections' => [
        'intro' => $intro, 'steps' => ['Call us'], 'faqs' => [['q' => 'Is it open?', 'a' => 'Yes it is']],
    ]])]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50]];
}

function runWrite(Page $page, ?string $note = null): void
{
    Page::whereKey($page->id)->update(['status' => PageStatus::Queued]);
    WritePage::dispatchSync($page->workspace_id, $page->id, $note, auth()->id());
}

it('tries a key before saving it, encrypted', function () {
    actAs(owner());
    Http::fakeSequence()->push(['error' => ['message' => 'Incorrect API key']], 401)
        ->push(['data' => [['id' => 'gpt-old', 'created' => 1], ['id' => 'gpt-new', 'created' => 2], ['id' => 'gpt-image-9', 'created' => 3], ['id' => 'text-embedding-3', 'created' => 4]]]);

    Livewire::test(AiKeys::class)->set('key', 'sk-secret-key-123456789')->call('save')->assertHasErrors('key');
    expect(AiConnection::count())->toBe(0);
    Livewire::test(AiKeys::class)->set('key', 'sk-secret-key-123456789')->call('save')->assertHasNoErrors()->assertDontSee('sk-secret-key');

    expect(AiConnection::first())->models->toBe(['gpt-new', 'gpt-old'])->api_key->toBe('sk-secret-key-123456789')->is_default->toBeTrue()
        ->and(DB::table('ai_connections')->value('api_key'))->not->toContain('secret');
});

it('lets only owners and admins change keys', function () {
    $owner = owner();
    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(AiKeys::class)->set('key', 'sk-secret-key-123456789')->call('save')->assertForbidden();
});

it('writes a page with Gemini', function () {
    actAs(owner());
    AiConnection::create(['provider' => 'gemini', 'api_key' => 'gem-key-12345678901234', 'model' => 'gemini-test', 'models' => ['gemini-test'], 'is_default' => true]);
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => answer('Hello from Leeds.')['choices'][0]['message']['content']]]]]], 'usageMetadata' => ['promptTokenCount' => 7, 'candidatesTokenCount' => 3]])]);
    $page = addPage(smallType());
    runWrite($page);
    expect($page->fresh())->status->toBe(PageStatus::ToCheck)->ai_model->toBe('Gemini gemini-test')->tokens_in->toBe(7);
    Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'gem-key-12345678901234') && ! str_contains($r->url(), 'gem-key'));
});

it('sends broken rules back to the AI and keeps the fixed text', function () {
    actAs(owner());
    addKey();
    Http::fakeSequence()->push(answer('We are the best in Leeds.'))->push(answer('We repair boilers in Leeds.'));
    $page = addPage(smallType());
    runWrite($page);

    $page = $page->fresh();
    expect($page)->status->toBe(PageStatus::ToCheck)->issues->toBe([])->revision->toBe(1)->tokens_in->toBe(200)
        ->and($page->content['sections']['intro'])->toBe('We repair boilers in Leeds.')
        ->and(PageVersion::count())->toBe(1);
    Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'It breaks these rules') && str_contains($r['messages'][1]['content'], 'the best'));
});

it('shows the reviewer what the AI could not fix', function () {
    actAs(owner());
    addKey();
    Http::fake(['*' => Http::response(answer('We are the best in Leeds.'))]);
    $page = addPage(smallType());
    runWrite($page);
    expect($page->fresh()->status)->toBe(PageStatus::ToCheck)->and($page->fresh()->mustFix())->toHaveCount(1);
    Http::assertSentCount(3);
});

it('fails with a clear reason, and waits and tries again when the AI is busy', function () {
    actAs(owner());
    addKey();
    $page = addPage(smallType());
    Http::fakeSequence()->push(['error' => ['message' => 'no', 'code' => 'insufficient_quota']], 429)->push(['error' => ['message' => 'slow down']], 429);

    runWrite($page);
    expect($page->fresh())->status->toBe(PageStatus::Failed)->error->toContain('no credit left');

    Page::whereKey($page->id)->update(['status' => PageStatus::Queued]);
    $job = (new WritePage($page->workspace_id, $page->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    $job->assertReleased(30);
    expect($page->fresh()->status)->toBe(PageStatus::Queued);

    $job->failed(null);
    expect($page->fresh()->status)->toBe(PageStatus::Failed);
});

it('writes nothing for a page taken out of the queue', function () {
    actAs(owner());
    addKey();
    Http::fake();
    $page = addPage(smallType());
    WritePage::dispatchSync($page->workspace_id, $page->id);
    Http::assertNothingSent();
    expect($page->fresh()->status)->toBe(PageStatus::Waiting);
});

it('queues only complete pages, once', function () {
    actAs(owner());
    Queue::fake();
    $type = smallType();
    $ready = addPage($type);
    addPage($type, 'York')->forceFill(['problems' => ['Local facts is empty.']])->save();

    Livewire::test(Index::class)->call('write');
    Queue::assertNothingPushed();
    addKey();
    Livewire::test(Index::class)->call('write')->call('write');
    Queue::assertPushed(WritePage::class, 1);
    expect($ready->fresh()->status)->toBe(PageStatus::Queued)->and(WriteQueue::add($ready))->toBeFalse();

    Livewire::test(Index::class)->call('stop');
    expect($ready->fresh()->status)->toBe(PageStatus::Waiting);
});

it('finds pages that differ only in the city', function () {
    actAs(owner());
    $type = smallType();
    $text = fn ($c) => ['meta_title' => '', 'meta_description' => '', 'sections' => ['intro' => "Homes in $c often need new valves and our engineers in $c check every radiator before they leave the house."]];
    addPage($type, 'York')->forceFill(['content' => $text('York'), 'status' => PageStatus::ToCheck])->save();
    $leeds = addPage($type);

    expect(Similarity::closest($leeds, $text('Leeds'))['percent'])->toBe(100)
        ->and(Similarity::closest($leeds, ['sections' => ['intro' => 'A completely different text about pipes, pumps and winter frost in old terraces.']])['percent'])->toBe(0);
});

it('keeps only plain text from the AI', function () {
    actAs(owner());
    $c = PageContent::fromAi(smallType()->definition(), "```json\n".json_encode(['meta_title' => "A\nB", 'sections' => [
        'intro' => "<p>One <b>two</b></p>\n\n<script>alert(1)</script>**Three** is < 5 mm", 'steps' => ['1. First', ['x']], 'faqs' => [['question' => 'Q?', 'answer' => 'A.'], 'junk'], 'other' => 'x',
    ]])."\n```");
    expect($c)->toBe(['meta_title' => 'A B', 'meta_description' => '', 'sections' => ['intro' => "One two\n\nThree is < 5 mm", 'steps' => ['First'], 'faqs' => [['q' => 'Q?', 'a' => 'A.']]]])
        ->and(PageContent::fromAi(smallType()->definition(), 'Sorry, no.'))->toBeNull();
});

/** A page with text, waiting for review. */
function writtenPage(): Page
{
    addKey();
    Http::fake(['*' => Http::response(answer('We repair boilers in Leeds.'))]);
    $page = addPage(smallType());
    runWrite($page);

    return $page->fresh();
}

it('approves, reopens and rejects with a reason', function () {
    actAs(owner());
    $page = writtenPage();
    Livewire::test(Show::class, ['page' => $page])->assertSee('We repair boilers in Leeds.')->call('approve');
    expect($page->fresh())->status->toBe(PageStatus::Approved)->reviewed_by->toBe(auth()->id());

    Livewire::test(Show::class, ['page' => $page])->call('reopen')->call('reject')->assertHasErrors('reason')
        ->set('reason', 'Too thin')->call('reject')->assertHasNoErrors()->assertSee('Too thin');
    expect($page->fresh()->status)->toBe(PageStatus::Rejected);
});

it('does not approve a text the reviewer has not seen', function () {
    actAs(owner());
    $page = writtenPage();
    $screen = Livewire::test(Show::class, ['page' => $page]);
    Page::whereKey($page->id)->update(['revision' => 2]);
    $screen->call('approve');
    expect($page->fresh()->status)->toBe(PageStatus::ToCheck);
});

it('checks a correction again, and can put an old version back', function () {
    actAs(owner());
    $page = writtenPage();
    Livewire::test(Show::class, ['page' => $page])->call('edit')
        ->set('form.sections.intro', 'We are the best.')->set('form.sections.steps', "One\nTwo")->call('saveEdit')->assertHasNoErrors()->assertSee('Must fix');
    expect($page->fresh()->content['sections']['steps'])->toBe(['One', 'Two'])->and($page->fresh()->revision)->toBe(2);

    Livewire::test(Show::class, ['page' => $page->fresh()])->call('restore', 1);
    expect($page->fresh()->content['sections']['intro'])->toBe('We repair boilers in Leeds.')->and(PageVersion::count())->toBe(3);
});

it('sends a change request with the current text to the AI', function () {
    actAs(owner());
    $page = writtenPage();
    Livewire::test(Show::class, ['page' => $page])->set('note', 'Mention radiators')->call('write');
    expect($page->fresh()->revision)->toBe(2);
    Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'Mention radiators') && str_contains($r['messages'][1]['content'], 'CURRENT PAGE'));
});

it('lets editors correct and comment but not approve, and viewers only look', function () {
    $owner = actAs(owner());
    $page = writtenPage();

    actAs(member($owner->currentWorkspace, Role::Editor));
    Livewire::test(Show::class, ['page' => $page])->set('comment', 'Looks good')->call('addComment')->assertSee('Looks good');
    Livewire::test(Show::class, ['page' => $page])->call('approve')->assertForbidden();
    Livewire::test(Show::class, ['page' => $page])->call('delete')->assertForbidden();

    actAs(member($owner->currentWorkspace, Role::Viewer));
    foreach (['write', 'edit', 'saveEdit', 'reject', 'reopen', 'addComment', 'delete'] as $action) {
        Livewire::test(Show::class, ['page' => $page])->call($action)->assertForbidden();
    }
    expect($page->fresh()->status)->toBe(PageStatus::ToCheck)->and(PageComment::count())->toBe(1);
});

it('shows the real counts on the overview', function () {
    actAs(owner());
    writtenPage();
    $this->get('/dashboard')->assertOk()->assertSee('1 page to check')->assertSee('1 page in this workspace, 0 of them live.')->assertSee('OpenAI, gpt-test');
    $this->get('/pages?stage=to_check')->assertOk()->assertSee('Boiler repair in Leeds');
    $this->get('/pages?stage=live')->assertOk()->assertSee('No pages match.');
    $this->get('/settings/ai')->assertOk()->assertSee('…7890');
    $this->get('/data')->assertOk();
});

it('lets the AI read the page again and corrects what it finds', function () {
    actAs(owner());
    addKey();
    $say = fn (array $v) => ['choices' => [['message' => ['content' => json_encode($v)]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50]];
    Http::fakeSequence()->push(answer('We repair boilers in York.'))->push($say(['must' => ['intro: York is wrong, write Leeds'], 'should' => ['steps: say more']]))->push($say(['sections' => ['intro' => 'We repair boilers in Leeds.']]));
    $type = smallType();
    $type->forceFill(['rules' => ['second_look' => true] + $type->rules])->save();
    $page = addPage($type);
    runWrite($page);
    $page = Page::find($page->id);
    expect($page->content['sections']['intro'])->toBe('We repair boilers in Leeds.')->and($page->content['sections']['steps'])->toBe(['Call us'])
        ->and($page->mustFix())->toBe([])->and($page->issues[0]['message'])->toContain('say more')->and($page->tokens_in)->toBe(300);
});
