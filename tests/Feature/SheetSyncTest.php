<?php

use App\Data\CsvTable;
use App\Data\DataException;
use App\Data\GoogleSheet;
use App\Jobs\SyncSheet;
use App\Livewire\Data\Index;
use App\Models\DataSource;
use App\Models\GoogleConnection;
use App\Models\Page;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const SHEET = '1AbCdEfGhIjKlMnOpQrStUvWxYz012345';

function sheetSource(): DataSource
{
    return DataSource::create(['page_type_id' => makeType(auth()->user())->id, 'kind' => 'sheet', 'name' => 'Towns', 'sheet_id' => SHEET, 'sheet_gid' => '7', 'mapping' => ['service' => 'Service', 'city' => 'City'], 'auto_sync' => true]);
}

it('reads a private sheet through the service account', function () {
    actAs(owner());
    $private = Http::response('<html>Sign in</html>', 200, ['Content-Type' => 'text/html']);
    Http::fake(['docs.google.com/*' => $private,
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
        'sheets.googleapis.com/*/values/*' => Http::response(['values' => [['Service', 'City', 'Note'], ['Boiler "repair"', 'Leeds, UK'], ['Boiler repair', 'York', "a\nb"]]]),
        'sheets.googleapis.com/*' => Http::response(['sheets' => [['properties' => ['sheetId' => 0, 'title' => 'One']], ['properties' => ['sheetId' => 7, 'title' => "Ann's towns"]]]])]);
    expect(fn () => GoogleSheet::fetch(SHEET, '7'))->toThrow(DataException::class, 'This sheet is private');

    $g = new GoogleConnection(['client_email' => 'robot@x.iam.gserviceaccount.com', 'private_key' => json_decode(keyFile(), true)['private_key']]);
    $g->save();
    $rows = array_map(fn ($l) => $l, CsvTable::parse(GoogleSheet::fetch(SHEET, '7'))->rows);
    expect($rows)->toHaveCount(2)->and($rows[0]['cells'])->toMatchArray(['Service' => 'Boiler "repair"', 'City' => 'Leeds, UK', 'Note' => '']);
    Http::assertSent(fn ($r) => str_contains(rawurldecode($r->url()), "/values/'Ann''s towns'"));
    expect(fn () => GoogleSheet::fetch(SHEET, '8'))->toThrow(DataException::class, 'no longer in the sheet');
});

it('syncs daily sheets by night and remembers why one failed', function () {
    $owner = actAs(owner());
    $source = sheetSource();
    Http::fakeSequence()->push("Service,City\nBoiler repair,Leeds\n", 200, ['Content-Type' => 'text/csv'])->push('', 404);
    app(CurrentWorkspace::class)->set(null);
    $run = fn () => app()->call([new SyncSheet($owner->currentWorkspace->id, $source->id), 'handle']);
    $run();
    $run();
    actAs($owner);
    expect(Page::count())->toBe(1)->and($source->fresh()->last_error)->toContain('no sheet');

    Livewire::test(Index::class)->assertSee('read every night')->call('toggleDaily', $source->public_id);
    expect($source->fresh()->auto_sync)->toBeFalse();
    $run(); // turned off: nothing is fetched (the fake has no answer left)
});

it('puts the night work on the schedule', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('daily-sheets')->expectsOutputToContain('billing-sync')->assertSuccessful();
});
