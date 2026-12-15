<?php

use App\Enums\Role;
use App\Livewire\PageTypes\Editor;
use App\Livewire\PageTypes\Index;
use App\Models\ActivityLog;
use App\Models\PageType;
use App\Models\User;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\Starters;
use App\Support\CurrentWorkspace;
use Livewire\Livewire;

function actAs(User $user): User
{
    test()->actingAs($user);
    app(CurrentWorkspace::class)->set($user->currentWorkspace, $user->roleIn($user->currentWorkspace));

    return $user;
}

function makeType(User $owner, string $starter = 'service_city'): PageType
{
    return app(CurrentWorkspace::class)->run($owner->currentWorkspace, function () use ($starter) {
        $t = new PageType(PageTypeSchema::normalize(Starters::get($starter)));
        $t->save();

        return $t;
    });
}

it('shows the starters to an owner with no page types', function () {
    $this->actingAs(owner())->get('/page-types')->assertOk()
        ->assertSee('Start from')->assertSee('Service in a city')->assertSee('/{product}-for-{industry}/');
});

it('creates a page type from a starter and opens the editor', function () {
    $owner = actAs(owner());

    $res = Livewire::test(Index::class)->call('create', 'service_city');
    $type = PageType::firstOrFail();

    $res->assertRedirect(route('page-types.edit', $type));
    expect($type->name)->toBe('Service in a city')
        ->and($type->workspace_id)->toBe($owner->current_workspace_id)
        ->and($type->created_by)->toBe($owner->id)
        ->and(ActivityLog::where('action', 'page_type.created')->exists())->toBeTrue();
});

it('opens the editor with a live preview built from the examples', function () {
    $owner = owner('Northwind Heating');
    $type = makeType($owner);

    $this->actingAs($owner)->get(route('page-types.edit', $type))->assertOk()
        ->assertSee('/boiler-repair-in-leeds/')
        ->assertSee('Boiler repair in Leeds | Northwind Heating')
        ->assertSee('What the AI is told');
});

it('saves changes and raises the version', function () {
    $owner = actAs(owner());
    $type = makeType($owner);

    Livewire::test(Editor::class, ['pageType' => $type])
        ->set('form.name', 'Boiler pages')
        ->set('form.url_pattern', '/{city}/{service}/')
        ->set('form.rules.banned_words', "cheap\nbargain")
        ->call('save')->assertHasNoErrors();

    $type->refresh();
    expect($type->name)->toBe('Boiler pages')
        ->and($type->url_pattern)->toBe('/{city}/{service}/')
        ->and($type->rules['banned_words'])->toBe(['cheap', 'bargain'])
        ->and($type->version)->toBe(2)
        ->and($type->updated_by)->toBe($owner->id);
});

it('keeps the name-only change on the same version', function () {
    $owner = actAs(owner());
    $type = makeType($owner);

    Livewire::test(Editor::class, ['pageType' => $type])->set('form.name', 'Renamed')->call('save');
    expect($type->fresh()->version)->toBe(1);
});

it('shows errors beside the inputs and saves nothing when the form is wrong', function () {
    $owner = actAs(owner());
    $type = makeType($owner);

    Livewire::test(Editor::class, ['pageType' => $type])
        ->set('tab', 'rules')
        ->set('form.url_pattern', '/{nope}/')
        ->call('save')
        ->assertHasErrors(['form.url_pattern'])
        ->assertSet('tab', 'address');

    expect($type->fresh()->url_pattern)->toBe('/{service}-in-{city}/');
});

it('adds, moves and removes fields and sections', function () {
    $owner = actAs(owner());
    $type = makeType($owner, 'blank');

    Livewire::test(Editor::class, ['pageType' => $type])
        ->call('addField')
        ->set('form.fields.2.label', 'Opening hours')
        ->call('moveField', 2, -1)
        ->call('addSection', 'faq')
        ->call('removeSection', 0)
        ->set('form.sections.0.heading', 'Questions about {topic}')
        ->call('save')->assertHasNoErrors();

    $type->refresh();
    expect(array_column($type->fields, 'key'))->toBe(['topic', 'opening_hours', 'place'])
        ->and($type->sections[0]['kind'])->toBe('faq');
});

it('checks a pasted text against the rules', function () {
    $owner = actAs(owner());
    $type = makeType($owner);

    Livewire::test(Editor::class, ['pageType' => $type])
        ->set('tab', 'rules')
        ->set('sample', 'We are the best in Leeds and delivery is guaranteed.')
        ->assertSee('Boast or unproven claim')
        ->assertSee('Promise');
});

it('lets editors and viewers look but not change', function (Role $role) {
    $owner = owner();
    $type = makeType($owner);
    $user = actAs(member($owner->currentWorkspace, $role));

    $this->get(route('page-types.edit', $type))->assertOk()->assertSee('Only the owner and admins can change page types.');
    Livewire::test(Editor::class, ['pageType' => $type])->set('form.name', 'X')->call('save')->assertForbidden();
    Livewire::test(Index::class)->call('create', 'blank')->assertForbidden();
    Livewire::test(Index::class)->call('archive', $type->public_id)->assertForbidden();
    expect($type->fresh()->name)->toBe('Service in a city');
})->with([Role::Editor, Role::Viewer]);

it('never opens another company\'s page type', function () {
    $type = makeType(owner('Company A'));
    $other = owner('Company B');

    $this->actingAs($other)->get(route('page-types.edit', $type))->assertNotFound();
    $this->actingAs($other)->get('/page-types')->assertOk()->assertDontSee('Service in a city</a>', false);
});

it('copies and archives page types', function () {
    $owner = actAs(owner());
    $type = makeType($owner);

    Livewire::test(Index::class)->call('duplicate', $type->public_id);
    $copy = PageType::where('name', 'Copy of Service in a city')->firstOrFail();
    expect($copy->status)->toBe('draft')->and($copy->version)->toBe(1)->and($copy->public_id)->not->toBe($type->public_id);

    Livewire::test(Index::class)->call('archive', $type->public_id);
    expect(PageType::count())->toBe(1)->and(PageType::withTrashed()->count())->toBe(2);
});
