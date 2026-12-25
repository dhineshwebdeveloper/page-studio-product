<?php

use App\Data\RowData;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\PromptBuilder;
use App\PageTypes\RuleChecker;
use App\PageTypes\Starters;
use App\Search\Asked;
use App\Writing\Dashes;
use App\Writing\PageContent;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

function cityType(array $rules = []): array
{
    $in = Starters::get('service_city');
    $in['rules'] = array_merge($in['rules'], $rules);

    return PageTypeSchema::normalize($in);
}

function codes(array $sections, array $meta = [], array $rules = [], array $values = []): array
{
    $type = cityType($rules);
    $row = $values + PageTypeSchema::exampleRow($type['fields'], 'Northwind');

    return collect(RuleChecker::check($type, $meta + ['meta_title' => 'Boiler repair in Leeds', 'meta_description' => 'Boiler repair in Leeds and nearby.', 'sections' => $sections], $row)['issues'])->pluck('message', 'code')->all();
}

it('takes long dashes out by their place in the sentence', function (string $in, string $out) {
    expect(Dashes::remove($in))->toBe($out);
})->with([
    ['Easy to fit — speeding up the job', 'Easy to fit, speeding up the job'],
    ['This is not optional — it is the law.', 'This is not optional. It is the law.'],
    ['Panels of 30–100 mm', 'Panels of 30-100 mm'],
    ['Open 9 AM – 6 PM', 'Open 9 AM to 6 PM'],
    ['The walls — and the roof — stay cool', 'The walls, and the roof, stay cool'],
    ['Rooms kept at –18 °C', 'Rooms kept at -18 °C'],
    ['PIR and PUF – Core differences', 'PIR and PUF: Core differences'],
    ['No dash here', 'No dash here'],
]);

it('keeps a hyphen in titles and never puts a colon in a question', function () {
    expect(Dashes::remove('Boiler repair — Leeds', title: true))->toBe('Boiler repair - Leeds')
        ->and(Dashes::remove('Repair or replace — What is cheaper?', question: true))->toBe('Repair or replace, What is cheaper?');
});

it('finds numbers that are not in the data, but not plain counting', function () {
    expect(codes(['intro' => 'We fitted 480 boilers for €9 each.'])['numbers'])->toContain('480')->toContain('9')
        ->and(codes(['intro' => 'It takes 3 steps. We cover LS1 to LS17.']))->not->toHaveKey('numbers')
        ->and(codes(['intro' => 'It lasts 8 years.']))->toHaveKey('numbers')
        ->and(codes(['intro' => 'We fitted 480 boilers.'], [], ['numbers_need_data' => false]))->not->toHaveKey('numbers')
        ->and(codes(['intro' => 'From £2,200 with fitting.'], [], [], ['service_facts' => ['A new boiler costs 2200 pounds']]))->not->toHaveKey('numbers');
});

it('wants the focus keyword where it is looked for', function () {
    $faqs = [['q' => 'Do you repair on Sundays in Leeds?', 'a' => 'Yes, in Leeds.']];
    expect(codes(['faqs' => $faqs], ['meta_title' => 'Heating help', 'meta_description' => 'Call us.']))->toHaveKeys(['keyword_title', 'keyword_description', 'keyword_question'])
        ->and(codes(['faqs' => [['q' => 'Who does boiler repair in Leeds?', 'a' => 'We do, across Leeds.']]]))->not->toHaveKeys(['keyword_title', 'keyword_description', 'keyword_question']);
});

it('sends back questions and answers that would fit any city', function () {
    $found = codes(['faqs' => [
        ['q' => 'What is a boiler?', 'a' => 'A machine that heats water for a home.'],
        ['q' => 'Do you come to Roundhay?', 'a' => 'Yes. Hard water causes limescale in boilers there, so we look for it.'],
        ['q' => 'Leeds or York: where are you?', 'a' => 'In Leeds.'],
    ]]);
    expect($found['about_question'])->toContain('What is a boiler?')->not->toContain('Roundhay')
        ->and($found['about_answer'])->toContain('What is a boiler?')->not->toContain('Roundhay')
        ->and($found['question_style'])->toContain('Leeds or York');
});

it('does not accept a row without enough facts of its own', function () {
    $type = cityType();
    $values = ['service' => 'Boiler repair', 'city' => 'Leeds', 'local_facts' => ['Hard water']];
    expect(RowData::problems($type['fields'], $values, 2)[0])->toContain('1 fact')
        ->and(RowData::problems($type['fields'], $values + ['service_facts' => ['Gas Safe registered']], 2))->toBe([]);
});

it('tells the writer the rules and the real searches', function () {
    $type = cityType();
    $p = PromptBuilder::build($type, PageTypeSchema::exampleRow($type['fields'], 'Northwind'), 'Northwind', ['boiler repair cost leeds']);
    expect($p['user'])->toContain('boiler repair cost leeds')->toContain('Every question is about Leeds')->toContain('"short": heading "In short"')
        ->and($p['system'])->toContain('long dash')->toContain('Write no number');
});

it('reads what people ask Google once and stops when Google does not answer', function () {
    actAs(owner());
    config(['studio.google_suggestions' => true]);
    Http::fake(['suggestqueries.google.com/*' => Http::response(json_encode(['x', ['Boiler repair cost', 'boiler repair near me']]))]);
    $type = cityType();
    $row = PageTypeSchema::exampleRow($type['fields'], 'Northwind');
    expect(Asked::about($type, $row, 'GB'))->toBe(['boiler repair cost', 'boiler repair near me']);
    $n = count(Http::recorded());
    Asked::about($type, $row, 'GB');
    expect(count(Http::recorded()))->toBe($n);

    Http::swap(new Factory);
    Http::fake(['*' => Http::response('', 429)]);
    expect(Asked::about($type, ['service' => 'Drain cleaning'] + $row))->toBe([]);
    Http::assertSentCount(1);
});

it('puts small corrections into the page and leaves the rest word for word', function () {
    $type = cityType();
    $page = PageContent::clean($type, ['meta_title' => 'Old', 'meta_description' => 'Same', 'sections' => ['intro' => 'Old text.', 'local' => 'Stays.']]);
    $new = PageContent::withEdits($type, $page, '{"meta_title": "New", "sections": {"intro": "New — text.", "local": ""}}');
    expect($new['meta_title'])->toBe('New')->and($new['meta_description'])->toBe('Same')
        ->and($new['sections']['intro'])->toBe('New, text.')->and($new['sections']['local'])->toBe('Stays.')
        ->and(PageContent::withEdits($type, $page, 'Sorry'))->toBeNull();
});
