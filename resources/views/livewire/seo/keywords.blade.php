<div>
    @php
        $path = fn ($u) => $u ? (parse_url($u, PHP_URL_PATH) ?: '/') : null;
        $hints = ['close' => 'Places 4 to 20. People already see you here; a fuller page, a better title or a few links can bring more of them.', 'losing' => 'At least 30% fewer clicks than in the 28 days before.', 'winning' => 'At least 30% more clicks than in the 28 days before.',
            'gaps' => 'Competitors are on the first two pages of Google for these, you are not.', 'tracked' => 'The place is written down with every website check. Google\'s own number is used first, then Semrush or Ahrefs.'];
    @endphp
    <div class="title-row"><div><h1>Searches</h1><p class="sub">What people type into Google, and where your website stands.</p></div></div>
    <x-seo.nav on="seo.keywords"/>
    <div class="filters" role="group" aria-label="Show">
        @foreach (\App\Livewire\Seo\Keywords::TABS as $k => $l)<button type="button" class="btn {{ $tab === $k ? 'on' : '' }}" aria-pressed="{{ $tab === $k ? 'true' : 'false' }}" wire:click="show('{{ $k }}')">{{ $l }}</button>@endforeach
    </div>
    <p class="hint" style="margin-bottom:12px">{{ $hints[$tab] }}</p>

    @if ($tab === 'tracked' && $canEdit)
        <form class="filters" wire:submit="track"><div class="grow"><label class="sr-only" for="k-add">Searches to follow</label><input id="k-add" class="input" style="width:100%" wire:model="add" placeholder="boiler repair leeds, boiler service" @error('add') aria-invalid="true" @enderror></div><button type="submit" class="btn primary">Follow</button></form>
        @error('add')<p class="error" role="alert">{{ $message }}</p>@enderror
    @endif

    @if ($rows->isEmpty())
        <p class="empty"><span>
            @if ($tab === 'tracked')You follow no searches yet.
            @elseif ($tab === 'gaps')Nothing to show. This needs Semrush or Ahrefs, and the websites of your competitors. <a href="{{ route('seo.tools') }}" style="text-decoration:underline">Set them up</a>, then check your website.
            @elseif (! $hasGoogle && ($tab !== 'close' || ! $hasTool))No searches yet. <a href="{{ route('google') }}" style="text-decoration:underline">Connect Search Console</a>, it is free.
            @else Nothing here at the moment.@endif
        </span></p>
    @else
        <div class="table-wrap"><table class="data">
            @if ($tab === 'close')
                <thead><tr><th>Search</th><th class="n">Place</th><th class="n">Seen</th><th class="n hide-sm">Clicks</th><th class="n hide-sm">Searches a month</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="c-{{ md5($r['term']) }}"><td><b style="font-weight:500">{{ $r['term'] }}</b><span class="sub" style="overflow-wrap:anywhere">{{ $path($r['url']) }}</span></td><td class="n num">{{ round($r['place'], 1) }}</td><td class="n num">{{ $r['seen'] === null ? '–' : number_format($r['seen']) }}</td><td class="n num hide-sm">{{ $r['clicks'] === null ? '–' : number_format($r['clicks']) }}</td><td class="n num hide-sm">{{ $r['volume'] === null ? '–' : number_format($r['volume']) }}</td>
                    <td class="n">@if ($canEdit)<button type="button" class="text-action" wire:click="track(@js($r['term']))">Follow</button>@endif</td></tr>@endforeach</tbody>
            @elseif ($tab === 'gaps')
                <thead><tr><th>Search</th><th class="n">Searches a month</th><th>Who is there</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="g-{{ md5($r['term']) }}"><td style="font-weight:500">{{ $r['term'] }}</td><td class="n num">{{ number_format($r['volume']) }}</td><td>@foreach ($r['who'] as $w)<a class="sub" style="overflow-wrap:anywhere" href="{{ preg_match('#^https?://#', $w['url']) ? $w['url'] : '#' }}" target="_blank" rel="noopener nofollow">{{ $w['domain'] }}, place {{ $w['place'] }}</a>@endforeach</td></tr>@endforeach</tbody>
            @elseif ($tab === 'tracked')
                <thead><tr><th>Search</th><th class="n">Place</th><th class="n">Since the start</th><th class="hide-sm">Page</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $r)
                    @php $first = collect($r->history)->first(fn ($h) => $h['p'] !== null)['p'] ?? null; $moved = $first !== null && $r->position !== null ? round($first - $r->position, 1) : null; @endphp
                    <tr wire:key="t-{{ $r->id }}"><td style="font-weight:500">{{ $r->term }}</td><td class="n num">{{ $r->position ?? 'Not found' }}</td>
                        <td class="n num">@if ($moved > 0)<span style="color:var(--positive)">{{ $moved }} better</span>@elseif ($moved < 0)<span style="color:var(--negative)">{{ abs($moved) }} lower</span>@else –@endif</td>
                        <td class="hide-sm" style="overflow-wrap:anywhere">{{ $path($r->url) ?? '–' }}</td><td class="n">@if ($canEdit)<button type="button" class="text-action" wire:click="untrack({{ $r->id }})">Stop</button>@endif</td></tr>@endforeach</tbody>
            @else
                <thead><tr><th>Search</th><th class="n">Clicks</th><th class="n">Before</th><th class="n hide-sm">Place</th><th class="n hide-sm">Before</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="w-{{ $r->id }}"><td><b style="font-weight:500">{{ $r->term }}</b><span class="sub" style="overflow-wrap:anywhere">{{ $path($r->url) }}</span></td><td class="n num">{{ number_format($r->clicks) }}</td><td class="n num">{{ number_format($r->prev_clicks) }}</td><td class="n num hide-sm">{{ $r->impressions ? $r->position : '–' }}</td><td class="n num hide-sm">{{ $r->prev_position ?? '–' }}</td></tr>@endforeach</tbody>
            @endif
        </table></div>
    @endif
</div>
