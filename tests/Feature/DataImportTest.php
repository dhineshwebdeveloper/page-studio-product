<?php

use App\Data\CsvTable;
use App\Data\DataException;
use App\Data\GoogleSheet;
use App\Data\RowImporter;
use App\Enums\PageStatus;
use App\Enums\Role;
use App\Livewire\Data\Import;
use App\Livewire\Data\Index;
use App\Livewire\Pages\RowForm;
use App\Livewire\PageTypes\Editor;
use App\Models\DataSource;
use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const SHEET = 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/edit?gid=77#gid=77';
const ROWS = "Service,City,Local facts\nBoiler repair,Leeds,Hard water | Old terraces\nBoiler repair,York,\nBoiler repair,,Fact\nBoiler Repair,leeds,Again\n";

it('reads CSV from different programs', function (string $csv) {
    $t = CsvTable::parse($csv);
    expect($t->columns)->toBe(['City', 'Fact'])->and($t->rows[0]['cells'])->toBe(['City' => 'Málaga', 'Fact' => 'a, b']);
})->with([
    'plain' => "City,Fact\nMálaga,\"a, b\"\n",
    'excel byte mark, semicolons' => "\xEF\xBB\xBFCity;Fact\r\nMálaga;a, b\r\n",
    'tabs' => "City\tFact\nMálaga\ta, b",
    'old windows encoding' => mb_convert_encoding("City;Fact\nMálaga;a, b\n", 'Windows-1252', 'UTF-8'),
    'utf-16' => "\xFF\xFE".mb_convert_encoding("City\tFact\nMálaga\ta, b\n", 'UTF-16LE', 'UTF-8'),
]);

it('names empty and repeated columns and keeps line numbers', function () {
    $t = CsvTable::parse("City,,City\n\nLeeds,x,y\n");
    expect($t->columns)->toBe(['City', 'Column 2', 'City (2)'])->and($t->rows[0]['line'])->toBe(3);
});

it('refuses empty and too long tables', function (string $csv) {
    expect(fn () => CsvTable::parse($csv))->toThrow(DataException::class);
})->with(['', "City\n", "City\n".str_repeat("x\n", CsvTable::MAX_ROWS + 1)]);

it('only accepts Google Sheet links', function (string $link) {
    expect(fn () => GoogleSheet::fromLink($link))->toThrow(DataException::class);
})->with(['http://127.0.0.1/', 'https://evil.example/https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345', 'https://docs.google.com.evil.example/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345', '']);

it('guesses which column fills which field', function () {
    $type = makeType(actAs(owner()));
    expect(RowImporter::guess($type->fields, ['CITY', 'Local Facts', 'service', 'Other']))
        ->toMatchArray(['service' => 'service', 'city' => 'CITY', 'local_facts' => 'Local Facts', 'areas' => '']);
});

it('imports a Google Sheet, then syncs changes without making copies', function () {
    $type = makeType(actAs(owner()));
    Http::fakeSequence()->push(ROWS, 200, ['Content-Type' => 'text/csv'])->push(ROWS, 200, ['Content-Type' => 'text/csv'])
        ->push("Service,City,Local facts\nBoiler repair,Leeds,New fact\nBoiler repair,Hull,Docks\n", 200, ['Content-Type' => 'text/csv']);

    Livewire::test(Import::class)->set('typeId', $type->public_id)->set('link', SHEET)
        ->call('read')->assertHasNoErrors()->assertSet('mapping.city', 'City')
        ->call('import')->assertHasNoErrors()->assertSee('2 added')->assertSee('City is empty')->assertSee('same address as row 2');

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/export') && $r['gid'] === '77');
    $leeds = Page::where('url_path', '/boiler-repair-in-leeds/')->firstOrFail();
    expect($leeds->values['local_facts'])->toBe(['Hard water', 'Old terraces'])->and($leeds->problems)->toBe([])
        ->and(Page::where('url_path', '/boiler-repair-in-york/')->first()->problems)->toBe(['Local facts is empty.']);

    $leeds->forceFill(['content' => ['meta_title' => 'x', 'meta_description' => 'x', 'sections' => []], 'status' => PageStatus::ToCheck])->save();
    Livewire::test(Index::class)->call('sync', DataSource::first()->public_id);
    expect(Page::count())->toBe(3)
        ->and($leeds->fresh()->values['local_facts'])->toBe(['New fact'])
        ->and($leeds->fresh()->data_changed)->toBeTrue()
        ->and(DataSource::first()->last_result)->toMatchArray(['added' => 1, 'updated' => 1]);
});

it('explains a private sheet', function () {
    makeType(actAs(owner()));
    Http::fake(['*' => Http::response('<html>Sign in</html>', 200, ['Content-Type' => 'text/html'])]);
    Livewire::test(Import::class)->set('link', SHEET)->call('read')->assertHasErrors('link')->assertSee('This sheet is private');
});

it('imports an uploaded CSV and needs the address columns', function () {
    makeType(actAs(owner()));
    $file = UploadedFile::fake()->createWithContent('cities.csv', "What,City,Local facts\nBoiler repair,Leeds,Hard water\n");
    Livewire::test(Import::class)->set('kind', 'csv')->set('file', $file)->call('read')
        ->call('import')->assertHasErrors('mapping.service')
        ->set('mapping.service', 'What')->call('import')->assertHasNoErrors();
    expect(Page::first()->title)->toBe('Boiler repair in Leeds')->and(DataSource::first()->name)->toBe('cities.csv');
});

it('adds a page by hand and refuses the same address twice', function () {
    makeType(actAs(owner()));
    $values = ['service' => 'Boiler repair', 'city' => 'Leeds', 'local_facts' => "One\nTwo"];
    Livewire::test(RowForm::class)->set('values', $values)->call('save')->assertRedirect(route('pages.show', Page::first()));
    expect(Page::first()->values['local_facts'])->toBe(['One', 'Two']);
    Livewire::test(RowForm::class)->set('values', $values)->call('save')->assertHasErrors('form');
    Livewire::test(RowForm::class)->set('values', ['service' => 'x'])->call('save')->assertHasErrors('form');
    expect(Page::count())->toBe(1);
});

it('moves waiting pages to the new address when the page type changes', function () {
    $type = makeType(actAs(owner()));
    Livewire::test(RowForm::class)->set('values', ['service' => 'Boiler repair', 'city' => 'Leeds', 'local_facts' => 'One'])->call('save');
    Livewire::test(Editor::class, ['pageType' => $type])->set('form.url_pattern', '/{city}/{service}/')->call('save')->assertHasNoErrors();
    expect(Page::first()->url_path)->toBe('/leeds/boiler-repair/');
});

it('keeps viewers and other companies out', function () {
    $owner = actAs(owner('A'));
    makeType($owner);
    Livewire::test(RowForm::class)->set('values', ['service' => 'Boiler repair', 'city' => 'Leeds', 'local_facts' => 'One'])->call('save');
    $page = Page::firstOrFail();

    $viewer = member($owner->currentWorkspace, Role::Viewer);
    $this->actingAs($viewer)->get('/data/new')->assertForbidden();
    $this->actingAs($viewer)->get('/pages/new')->assertForbidden();
    $this->actingAs($viewer)->get(route('pages.show', $page))->assertOk();

    $other = owner('B');
    $this->actingAs($other)->get(route('pages.show', $page))->assertNotFound();
    $this->actingAs($other)->get(route('pages.data', $page))->assertNotFound();
    $this->actingAs($other)->get('/pages')->assertOk()->assertDontSee('Boiler repair in Leeds');
});
