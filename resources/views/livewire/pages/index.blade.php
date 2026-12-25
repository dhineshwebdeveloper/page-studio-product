<div @if ($busy) wire:poll.5s @endif>
    <div class="title-row">
        <div>
            <h1>Pages</h1>
            <p class="sub">{{ $total ? number_format($total).' '.str('page')->plural($total).', '.number_format($stages['to_check']['count']).' to check.' : 'Every data row becomes one page here.' }}</p>
        </div>
        @if ($canEdit && $types->isNotEmpty())
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="btn" href="{{ route('data.new') }}">Add a sheet or file</a>
                <a class="btn" href="{{ route('pages.new') }}"><x-icon name="plus" style="width:14px;height:14px"/>Add a page</a>
            </div>
        @endif
    </div>

    @if ($canEdit && $blocked && $total)
        <p class="notice" style="margin-bottom:16px">{{ $blocked }} <a href="{{ route(\App\Writing\WriteQueue::fix()[0]) }}" style="text-decoration:underline;font-weight:500">{{ \App\Writing\WriteQueue::fix()[1] }}</a></p>
    @endif

    @if ($canEdit)
        @foreach ($drafts as $d)
            <div class="notice" style="margin-bottom:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap" wire:key="draft-{{ $d->id }}">
                <span style="flex:1 1 300px">The page type <b>{{ $d->name }}</b> is still a draft, so its pages cannot be written. Look through its sections and rules, then switch it on.</span>
                <a class="btn" href="{{ route('page-types.edit', $d) }}">Look at it</a>
                @if ($canManage)<button type="button" class="btn primary" wire:click="activate('{{ $d->public_id }}')">Switch it on</button>@endif
            </div>
        @endforeach
        @if ($incomplete && ! $ready && $drafts->isEmpty())
            <p class="notice" style="margin-bottom:16px">{{ $incomplete }} {{ $incomplete === 1 ? 'page needs' : 'pages need' }} more data first. What is missing stands under each page; open it and choose "Change the data".</p>
        @endif
    @endif

    <div class="tabs" role="tablist" aria-label="Stage">
        <button type="button" role="tab" aria-selected="{{ $stage === '' ? 'true' : 'false' }}" wire:click="$set('stage', '')">All<span class="count num">{{ number_format($total) }}</span></button>
        @foreach ($stages as $key => $s)
            <button type="button" role="tab" aria-selected="{{ $stage === $key ? 'true' : 'false' }}" wire:click="$set('stage', '{{ $key }}')">{{ $s['label'] }}<span class="count num">{{ number_format($s['count']) }}</span></button>
        @endforeach
    </div>

    <div class="filters">
        <div class="grow"><label class="sr-only" for="p-q">Search pages</label><input id="p-q" type="search" class="input" style="width:100%" placeholder="Search heading or address" wire:model.live.debounce.300ms="search"></div>
        @if ($types->count() > 1)
            <label class="sr-only" for="p-type">Page type</label>
            <select id="p-type" class="input" wire:model.live="type"><option value="">All page types</option>@foreach ($types as $t)<option value="{{ $t->public_id }}">{{ $t->name }}</option>@endforeach</select>
        @endif
        @if ($canEdit)
            <div class="end">
                @if ($selected)
                    <span class="meta num">{{ count($selected) }} selected</span>
                    <button type="button" class="btn danger" wire:click="deleteSelected" wire:confirm="Delete the selected pages that have no text yet?">Delete</button>
                    <button type="button" class="btn primary" wire:click="write" @disabled($blocked)>Write selected</button>
                    @if ($canPublish)<button type="button" class="btn" wire:click="publish" @disabled($noSite)>Publish selected</button>@endif
                @else
                    @if ($queued)<button type="button" class="btn" wire:click="stop">Stop the queue</button>@endif
                    @if ($canPublish && $approved)<button type="button" class="btn" wire:click="publish" wire:confirm="Put {{ number_format($approved) }} approved {{ str('page')->plural($approved) }} on your website now?" @disabled($noSite) @if ($noSite) title="{{ $noSite }}" @endif>Publish {{ number_format($approved) }} approved</button>@endif
                    @if ($ready)<button type="button" class="btn primary" wire:click="write" wire:confirm="Write {{ number_format($ready) }} {{ str('page')->plural($ready) }} now? Your AI account is charged for them." @disabled($blocked)>Write {{ number_format($ready) }} ready {{ str('page')->plural($ready) }}</button>@endif
                @endif
            </div>
        @endif
    </div>

    @if ($pages->isEmpty())
        <p class="empty">{{ $total ? 'No pages match.' : 'No pages yet.' }}</p>
    @else
        <div class="table-wrap">
            <table class="data stack {{ $canEdit ? 'pick' : '' }}">
                <thead><tr>@if ($canEdit)<th style="width:28px"><span class="sr-only">Select</span></th>@endif<th>Page</th><th>Stage</th><th class="hide-sm">Checks</th><th class="n hide-sm">Words</th><th class="n hide-sm">Closest page</th></tr></thead>
                <tbody>
                @foreach ($pages as $p)
                    @php $must = count($p->mustFix()); $notes = count($p->issues ?? []) - $must; @endphp
                    <tr wire:key="p-{{ $p->id }}">
                        @if ($canEdit)<td><input type="checkbox" value="{{ $p->public_id }}" wire:model.live="selected" aria-label="Select {{ $p->title }}" style="width:16px;height:16px;accent-color:var(--text)"></td>@endif
                        <td>
                            <a href="{{ route('pages.show', $p) }}" style="font-weight:500">{{ $p->title }}</a>
                            <span class="sub mono" style="overflow-wrap:anywhere">{{ $p->url_path }}</span>
                            @if ($p->problems)<span class="sub" style="color:var(--warning)">{{ implode(' ', $p->problems) }}</span>@endif
                            @if ($p->publish_error)<span class="sub" style="color:var(--negative)">Not published: {{ $p->publish_error }}</span>@endif
                            @if ($p->error)<span class="sub" style="color:var(--negative)">{{ $p->error }}</span>@endif
                        </td>
                        <td><span class="pill {{ $p->status->tone() }}">{{ $p->status->label() }}</span></td>
                        <td class="hide-sm" style="white-space:nowrap">
                            @if ($p->issues === null)<span style="color:var(--muted)">—</span>
                            @elseif ($must)<span class="pill neg">{{ $must }} must fix</span>
                            @elseif ($notes){{ $notes }} {{ str('note')->plural($notes) }}
                            @else Passed @endif
                            @if ($p->data_changed)<span class="sub">Data changed since</span>@endif
                        </td>
                        <td class="n num hide-sm">{{ $p->words ?: '—' }}</td>
                        <td class="n num hide-sm">{{ $p->issues === null ? '—' : $p->similarity.'%' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:16px">{{ $pages->links() }}</div>
    @endif
</div>
