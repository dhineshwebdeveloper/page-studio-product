<div>
    <div class="title-row">
        <div>
            <p class="meta" style="margin-bottom:4px"><a href="{{ route('data') }}" class="text-action" style="font-weight:400;color:var(--muted)">Data</a> /</p>
            <h1>{{ $sourceId ? 'Data source' : 'Add a sheet or file' }}</h1>
        </div>
    </div>

    @if ($types->isEmpty())
        <p class="empty">Set up a page type first: it says which data each page needs. <a href="{{ route('page-types', ['new' => 1]) }}" style="text-decoration:underline;font-weight:500">Choose one</a></p>
    @else
    <form class="settings-row" style="padding-top:0" wire:submit="read">
        <div><h2>Where the rows are</h2><p class="desc">The first row must hold the column names. Each row under it becomes one page.</p>
            <p class="desc" style="margin-top:8px">No list yet? <button type="button" class="text-action" style="text-decoration:underline" wire:click="example">Download an example file</button> with the right columns, fill it in Excel and bring it back.</p></div>
        <div class="settings-panel">
            <div class="field">
                <label for="d-type">Page type</label>
                <select id="d-type" class="input" wire:model.live="typeId" @disabled($sourceId)>
                    @foreach ($types as $t)<option value="{{ $t->public_id }}">{{ $t->name }}{{ $t->isActive() ? '' : ' (draft)' }}</option>@endforeach
                </select>
                @error('typeId')<p class="error">{{ $message }}</p>@enderror
            </div>
            @unless ($sourceId)
                <div class="field">
                    <label for="d-kind">Bring in from</label>
                    <select id="d-kind" class="input" wire:model.live="kind"><option value="sheet">Google Sheet</option><option value="csv">CSV file</option></select>
                </div>
            @endunless
            @if ($kind === 'sheet')
                <div class="field">
                    <label for="d-link">Link of the sheet</label>
                    <input id="d-link" type="url" class="input" wire:model.live.blur="link" placeholder="https://docs.google.com/spreadsheets/d/…" autocomplete="off" aria-describedby="d-link-h" @error('link') aria-invalid="true" @enderror>
                    @error('link')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <p class="hint" id="d-link-h">In Google Sheets choose Share, then "Anyone with the link" as Viewer. Open the right tab before you copy the link.</p>
                </div>
            @else
                <div class="field">
                    <label for="d-file">CSV file</label>
                    <input id="d-file" type="file" class="input" style="padding:8px 12px" wire:model="file" accept=".csv,.txt,.tsv,text/csv" aria-describedby="d-file-h" @error('file') aria-invalid="true" @enderror>
                    @error('file')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <p class="hint" id="d-file-h">Up to 2 MB and {{ number_format(\App\Data\CsvTable::MAX_ROWS) }} rows. From Excel: Save as, CSV UTF-8.</p>
                </div>
            @endif
            <div class="actions">
                <button class="btn {{ $columns ? '' : 'primary' }}" type="submit" wire:loading.attr="disabled" wire:target="read,file">
                    <span wire:loading.remove wire:target="read">{{ $columns ? 'Read again' : 'Read the columns' }}</span><span wire:loading wire:target="read">Reading…</span>
                </button>
            </div>
        </div>
    </form>

    @if ($columns && $this->type)
        <form class="settings-row" wire:submit="import">
            <div>
                <h2>Match the columns</h2>
                <p class="desc">{{ number_format($rowCount) }} {{ str('row')->plural($rowCount) }} found. Say which column fills each field. Matches are kept for the next sync.</p>
                <p class="desc">List fields split a cell at line breaks, or at | or ; when it has none.</p>
            </div>
            <div class="settings-panel">
                @foreach ($this->type->fields as $f)
                    <div class="map-row" wire:key="map-{{ $f['key'] }}">
                        <label for="m-{{ $f['key'] }}" style="font-weight:500">{{ $f['label'] }}<span class="hint" style="display:block;font-weight:400">{{ in_array($f['key'], $addressFields) ? 'Needed, in the address' : ($f['required'] ? 'Needed' : 'Optional') }}</span></label>
                        <div>
                            <select id="m-{{ $f['key'] }}" class="input" wire:model.live="mapping.{{ $f['key'] }}" @error('mapping.'.$f['key']) aria-invalid="true" @enderror>
                                <option value="">Not in this data</option>
                                @foreach ($columns as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                            </select>
                            @error('mapping.'.$f['key'])<p class="error" style="margin-top:4px">{{ $message }}</p>@enderror
                        </div>
                        <span class="sample">{{ ($mapping[$f['key']] ?? '') !== '' ? (($sample[$mapping[$f['key']]] ?? '') ?: 'Empty in the first row') : '' }}</span>
                    </div>
                @endforeach
                <div class="actions">
                    <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="import">
                        <span wire:loading.remove wire:target="import">Bring in {{ number_format($rowCount) }} {{ str('row')->plural($rowCount) }}</span><span wire:loading wire:target="import">Bringing in…</span>
                    </button>
                </div>
            </div>
        </form>
    @endif

    @if ($result)
        <section class="panel" role="status" aria-labelledby="res-h">
            <header><h2 id="res-h">Done</h2><a class="btn primary" href="{{ route('pages', ['stage' => 'waiting']) }}">See the pages</a></header>
            <p>{{ number_format($result['added']) }} added, {{ number_format($result['updated']) }} updated, {{ number_format($result['unchanged']) }} unchanged, {{ number_format($result['skipped']) }} skipped.</p>
            @if ($result['incomplete'])<p class="notice" style="margin-top:12px">{{ number_format($result['incomplete']) }} {{ $result['incomplete'] === 1 ? 'page needs' : 'pages need' }} more data before the AI can write {{ $result['incomplete'] === 1 ? 'it' : 'them' }}.</p>@endif
            @if ($result['reasons'])
                <h3 style="font-weight:500;margin-top:16px">Skipped rows</h3>
                <ul class="reasons">@foreach ($result['reasons'] as $r)<li>{{ $r }}</li>@endforeach</ul>
                @if ($result['skipped'] > count($result['reasons']))<p class="hint" style="margin-top:8px">And {{ number_format($result['skipped'] - count($result['reasons'])) }} more.</p>@endif
            @endif
        </section>
    @endif
    @endif
</div>
