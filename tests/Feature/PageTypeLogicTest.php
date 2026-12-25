<?php

use App\PageTypes\PageTypeSchema;
use App\PageTypes\PromptBuilder;
use App\PageTypes\RuleChecker;
use App\PageTypes\Starters;
use Illuminate\Validation\ValidationException;

function serviceType(array $override = []): array
{
    return PageTypeSchema::normalize(array_replace_recursive(Starters::get('service_city'), $override));
}

function errorsOf(array $in): array
{
    try {
        PageTypeSchema::normalize($in);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('accepts every starter as it is', function (string $key) {
    $type = PageTypeSchema::normalize(Starters::get($key));
    expect($type['fields'])->not->toBeEmpty()->and($type['sections'])->not->toBeEmpty();
})->with(array_keys(Starters::all()));

it('finds and fills tokens', function () {
    expect(PageTypeSchema::tokens('/{service}-in-{city}/{city}/'))->toBe(['service', 'city'])
        ->and(PageTypeSchema::fill('/{service}-in-{city}/', ['service' => 'Boiler Repair', 'city' => 'St Albans'], true))->toBe('/boiler-repair-in-st-albans/')
        ->and(PageTypeSchema::fill('{service} in {city}', ['service' => 'Boiler repair', 'city' => 'Leeds']))->toBe('Boiler repair in Leeds');
});

it('refuses tokens with no field behind them', function () {
    $in = Starters::get('service_city');
    $in['url_pattern'] = '/{service}-in-{town}/';
    $in['seo']['title_pattern'] = '{service} | {brand}';
    $in['sections'][0]['heading'] = 'About {nothing}';

    expect(errorsOf($in))->toHaveKeys(['url_pattern', 'seo.title_pattern', 'sections.0.heading']);
});

it('needs a URL token, clean field keys and no duplicates', function () {
    $in = Starters::get('service_city');
    $in['url_pattern'] = '/our-services/';
    $in['fields'][1]['key'] = 'service';
    $in['fields'][2]['key'] = 'Bad Key!';
    $in['fields'][3]['key'] = 'company';

    expect(errorsOf($in))->toHaveKeys(['url_pattern', 'fields.1.key', 'fields.2.key', 'fields.3.key']);
});

it('makes a key from the label when none is given', function () {
    $in = Starters::get('blank');
    $in['fields'][] = ['label' => 'Opening hours', 'type' => 'text'];
    $out = PageTypeSchema::normalize($in);

    expect(collect($out['fields'])->last()['key'])->toBe('opening_hours');
});

it('needs a fact field when facts are required', function () {
    $in = Starters::get('blank');
    $in['rules']['facts_required'] = 2;

    expect(errorsOf($in))->toHaveKey('rules.facts_required');
});

it('cleans rules into their ranges and splits banned words', function () {
    $out = serviceType(['rules' => ['min_words' => 99999, 'similarity_flag' => 1, 'banned_words' => "cheap, cheap\nbargain,  "]]);

    expect($out['rules']['min_words'])->toBe(5000)
        ->and($out['rules']['similarity_flag'])->toBe(5)
        ->and($out['rules']['banned_words'])->toBe(['cheap', 'bargain']);
});

it('builds the AI instructions from the data and the rules', function () {
    $type = serviceType(['rules' => ['banned_words' => ['cheap']], 'writing' => ['about' => 'Family heating firm since 1998.']]);
    $row = PageTypeSchema::exampleRow($type['fields'], 'Northwind Heating');
    $p = PromptBuilder::build($type, $row, 'Northwind Heating');

    expect($p['url'])->toBe('/boiler-repair-in-leeds/')
        ->and($p['h1'])->toBe('Boiler repair in Leeds')
        ->and($p['system'])->toContain('You write web pages for Northwind Heating.')
        ->toContain('Family heating firm since 1998.')
        ->toContain('Never use these words: cheap.')
        ->toContain('"usually"')
        ->and($p['user'])->toContain('Hard water across parts of Leeds')
        ->toContain('"faqs": heading "Questions people ask", 6 questions')
        ->toContain('Use at least 2 different facts');
});

it('leaves out rules that are switched off', function () {
    $type = serviceType(['rules' => ['no_hype' => false, 'delivery_times_need_data' => false]]);
    $p = PromptBuilder::build($type, PageTypeSchema::exampleRow($type['fields'], 'X'), 'X');

    expect($p['system'])->not->toContain('No hype')->not->toContain('delivery, response or completion time');
});

describe('rule checker', function () {
    function goodPage(): array
    {
        $para = str_repeat('Victorian terraces in Headingley often have older heating systems that need careful work. ', 24);

        return [
            'meta_title' => 'Boiler repair in Leeds | Northwind',
            'meta_description' => 'Gas Safe boiler repair across Leeds, from Headingley to Roundhay.',
            'sections' => [
                'short' => $para,
                'intro' => $para,
                'local' => $para.' Hard water in Leeds causes limescale in boilers.',
                'process' => ['You call.', 'We visit.', 'We find the fault.', 'We repair it.', 'We test it.'],
                'why' => ['Gas Safe registered engineers.', 'The call-out charge is included.', 'Local team.', 'Clear prices.'],
                'faqs' => array_fill(0, 6, ['q' => 'Do you cover Roundhay?', 'a' => str_repeat('Yes, our engineers work across Roundhay and the rest of north Leeds. ', 3)]),
            ],
        ];
    }

    function issues(array $page, array $override = [], ?array $row = null): array
    {
        $type = serviceType($override);
        $row ??= PageTypeSchema::exampleRow($type['fields'], 'Northwind');

        return collect(RuleChecker::check($type, $page, $row)['issues'])->pluck('level', 'code')->all();
    }

    it('passes a good page', function () {
        expect(array_filter(issues(goodPage()), fn ($l) => $l === 'must'))->toBe([]);
    });

    it('flags missing sections and short pages as must fix', function () {
        $page = goodPage();
        unset($page['sections']['local']);
        $page['sections']['intro'] = 'Short.';

        expect(issues($page))->toMatchArray(['missing_section' => 'must', 'too_short' => 'must']);
    });

    it('flags hype, promises, banned words and unbacked claims', function () {
        $page = goodPage();
        $page['sections']['intro'] .= ' We are the best boiler firm in Leeds. Repairs are guaranteed. Our work is cheap. All parts are certified.';

        expect(issues($page, ['rules' => ['banned_words' => ['cheap']]]))->toMatchArray([
            'hype' => 'must', 'promise' => 'must', 'banned' => 'must', 'claim' => 'must',
        ]);
    });

    it('needs "usually" on a time that is in the data, and refuses times that are not', function () {
        $page = goodPage();
        $page['sections']['intro'] .= ' We reach you within 2 hours.';
        $type = serviceType();
        $row = PageTypeSchema::exampleRow($type['fields'], 'N');

        expect(issues($page, [], $row))->toHaveKey('time_without_usually');

        $row['response_time'] = '';
        expect(issues($page, [], $row))->toHaveKey('time_not_in_data');

        $page['sections']['intro'] = str_replace('We reach you within 2 hours.', 'We usually reach you within 2 hours.', $page['sections']['intro']);
        $row['response_time'] = 'usually within 2 hours';
        expect(issues($page, [], $row))->not->toHaveKey('time_without_usually')->not->toHaveKey('time_not_in_data');
    });

    it('flags speed promises', function () {
        $page = goodPage();
        $page['sections']['intro'] .= ' Engineers are dispatched quickly to your home.';
        expect(issues($page))->toHaveKey('speed');
    });

    it('counts facts used, rephrased or not', function () {
        $type = serviceType();
        expect(RuleChecker::usesFact('Lots of Victorian terraces in Headingley run older heating systems.', 'Many homes in Headingley are Victorian terraces with older heating systems'))->toBeTrue()
            ->and(RuleChecker::usesFact('We fix boilers.', 'Hard water across parts of Leeds causes limescale in boilers'))->toBeFalse();

        $page = goodPage();
        $page['sections']['short'] = $page['sections']['local'] = $page['sections']['intro'] = str_repeat('We repair boilers of every make for homes and offices. ', 20);
        $page['sections']['why'] = ['Friendly team.', 'Clear prices.', 'Tidy work.', 'Local people.'];
        expect(issues($page))->toHaveKey('facts');
    });

    it('notes a row with no facts instead of asking the AI to fix it', function () {
        $type = serviceType();
        $row = PageTypeSchema::exampleRow($type['fields'], 'N');
        $row['local_facts'] = [];
        $row['service_facts'] = [];
        $row['response_time'] = '';

        expect(issues(goodPage(), [], $row))->toMatchArray(['no_facts' => 'note'])->not->toHaveKey('facts');
    });

    it('notes keyword stuffing and text copied from the data', function () {
        $page = goodPage();
        $page['sections']['intro'] .= str_repeat(' Boiler repair in Leeds.', 5);
        $type = serviceType();
        $row = PageTypeSchema::exampleRow($type['fields'], 'N');
        $row['local_facts'][] = 'The council runs a scheme that helps older people in north Leeds pay for new heating';
        $page['sections']['local'] .= ' The council runs a scheme that helps older people in north Leeds pay for new heating.';

        expect(issues($page, [], $row))->toMatchArray(['keyword' => 'note', 'copied' => 'note']);
    });

    it('catches boasts with any trade word', function () {
        foreach (['the leading installer in Leeds', 'a premier heating firm', 'the foremost boiler specialists'] as $text) {
            $res = RuleChecker::check(serviceType(), ['sections' => ['x' => $text]], [], false);
            expect(collect($res['issues'])->pluck('code')->all())->toContain('hype');
        }
        $res = RuleChecker::check(serviceType(), ['sections' => ['x' => 'Leading the cable through the wall takes care.']], [], false);
        expect(collect($res['issues'])->pluck('code')->all())->not->toContain('hype');
    });

    it('checks only wording when asked (the builder test box)', function () {
        $type = serviceType();
        $res = RuleChecker::check($type, ['sections' => ['x' => 'The best service, guaranteed.']], [], false);
        expect(collect($res['issues'])->pluck('code')->all())->toBe(['hype', 'promise']);
    });
});
