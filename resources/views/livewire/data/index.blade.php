<div>
    @php $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone; @endphp
    <div class="title-row">
        <div>
            <h1>Data</h1>
            <p class="sub">Each row becomes one page. Bring rows in from a Google Sheet or a CSV file, or type them.</p>
        </div>
        @if ($canEdit && $hasTypes)
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="btn" href="{{ route('pages.new') }}">Type a row</a>
                <a class="btn primary" href="{{ route('data.new') }}"><x-icon name="plus" style="width:14px;height:14px"/>Add a sheet or file</a>
            </div>
        @endif
    </div>

    @if (! $hasTypes)
        <p class="empty"><span>First set up a page type: it says which data each page needs. <a class="card-link" style="text-decoration:underline" href="{{ route('page-types') }}">Go to page types</a></span></p>
    @elseif ($sources->isEmpty())
        <p class="empty">No sheets or files yet.</p>
    @else
        <div class="table-wrap">
            <table class="data stack">
                <thead><tr><th>Source</th><th>Page type</th><th class="n">Pages</th><th class="hide-sm">Last read</th><th class="n"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($sources as $s)
                    <tr wire:key="s-{{ $s->id }}">
                        <td>
                            <span style="font-weight:500">{{ $s->name }}</span>
                            <span class="sub">{{ $s->isSheet() ? ($s->auto_sync ? 'Google Sheet, read every night' : 'Google Sheet') : 'CSV file' }}</span>
                            @if ($s->last_error)<span class="sub" style="color:var(--negative)">{{ $s->last_error }}</span>@endif
                            @if ($s->last_result['reasons'] ?? [])
                                <details class="sub"><summary style="cursor:pointer">{{ $s->last_result['skipped'] }} {{ str('row')->plural($s->last_result['skipped']) }} skipped</summary>
                                    <ul class="reasons">@foreach ($s->last_result['reasons'] as $r)<li>{{ $r }}</li>@endforeach</ul>
                                </details>
                            @endif
                        </td>
                        <td>{{ $s->pageType->name }}@if ($s->pageType->trashed())<span class="sub">Archived</span>@endif</td>
                        <td class="n num">{{ number_format($s->pages_count) }}</td>
                        <td class="hide-sm num" style="color:var(--muted)">{{ $s->synced_at?->timezone($tz)->format('j M Y H:i') ?? 'Never' }}</td>
                        <td class="n" style="white-space:nowrap">
                            @if ($canEdit)
                                @if (! $s->pageType->trashed())
                                    @if ($s->isSheet())
                                        <button type="button" class="text-action" wire:click="sync('{{ $s->public_id }}')" wire:loading.attr="disabled" wire:target="sync('{{ $s->public_id }}')">Sync now</button>
                                        <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                    @endif
                                    @if ($s->isSheet())
                                        <button type="button" class="text-action" wire:click="toggleDaily('{{ $s->public_id }}')">{{ $s->auto_sync ? 'Stop daily sync' : 'Sync daily' }}</button>
                                        <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                    @endif
                                    <a class="text-action" href="{{ route('data.edit', $s) }}">{{ $s->isSheet() ? 'Columns' : 'New file' }}</a>
                                    <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                @endif
                                <button type="button" class="text-action neg" wire:click="remove('{{ $s->public_id }}')" wire:confirm="Remove {{ $s->name }}? Its pages stay.">Remove</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top:12px">Syncing adds new rows and updates changed ones. A row deleted from the sheet keeps its page here.</p>
    @endif
    @if ($byHand)<p class="meta" style="margin-top:12px">{{ number_format($byHand) }} {{ str('page')->plural($byHand) }} without a sheet or file.</p>@endif
</div>
