<div @if ($running) wire:poll.5s @endif>
    <div class="title-row"><div><h1>Advisor</h1><p class="sub">The AI reads your numbers, your main pages and the news of Google and Bing, and says what to do next.</p></div>
        @if ($canEdit)<button type="button" class="btn primary" wire:click="write" @disabled($running || $blocked) wire:confirm="Let the AI write new advice? Your AI account is charged for it.">{{ $running ? 'Reading…' : ($advice ? 'Look again' : 'Get advice') }}</button>@endif</div>
    <x-seo.nav on="seo.advice"/>
    @if ($blocked && $canEdit)<p class="hint" style="margin-bottom:12px">{{ $blocked }}</p>@endif
    @if ($error)<p class="notice" role="alert" style="margin-bottom:16px">{{ $error }}</p>@endif
    @if ($running)<p class="notice" role="status" style="margin-bottom:16px">The AI reads your pages and numbers. This takes a minute or two.</p>@endif

    @if ($advice)
        <p style="max-width:75ch;font-size:15px;line-height:24px">{{ $advice->summary }}</p>
        <p class="meta" style="margin:6px 0 20px">Written by the AI on {{ $advice->created_at->timezone($tz)->format('j M Y') }}. It changes nothing by itself.</p>
        @foreach ($advice->items as $n => $i)
            <article class="fix" wire:key="v-{{ $advice->id }}-{{ $n }}">
                <header><div style="min-width:0"><h2>{{ $i['title'] }}</h2>@if ($i['url'])<a class="meta" style="overflow-wrap:anywhere;text-decoration:underline" href="{{ $i['url'] }}" target="_blank" rel="noopener nofollow">{{ parse_url($i['url'], PHP_URL_PATH) ?: '/' }}</a>@endif</div>
                    <span class="pill {{ $i['done'] ? 'pos' : '' }}">{{ $i['done'] ? 'Done' : \App\Seo\Advisor::AREAS[$i['area']] }}</span></header>
                @unless ($i['done'])
                    <p style="margin-top:8px;max-width:75ch">{{ $i['why'] }}</p>
                    @if ($i['how'])<ul class="reasons" style="margin-top:8px">@foreach ($i['how'] as $h)<li>{{ $h }}</li>@endforeach</ul>@endif
                    @if ($i['text'])<div class="change"><div class="after" style="grid-column:1/-1" x-data="{ done: false }"><b>Text for the start of the page</b><p x-ref="t">{{ $i['text'] }}</p><button type="button" class="text-action" style="margin-top:8px" x-on:click="navigator.clipboard.writeText($refs.t.textContent).then(() => done = true)" x-text="done ? 'Copied' : 'Copy'">Copy</button></div></div>@endif
                @endunless
                <div class="fix-actions">@if (! $i['done'] && $i['where'] !== 'website')<a class="btn" href="{{ route($i['where']) }}">Open {{ \App\Seo\Advisor::PLACES[$i['where']] }}</a>@endif @if ($canEdit)<button type="button" class="btn ghost" wire:click="tick({{ $n }})">{{ $i['done'] ? 'Open again' : 'Mark as done' }}</button>@endif</div>
            </article>
        @endforeach
    @elseif (! $running)
        <p class="empty">No advice yet. The more is connected, the better it gets: Search Console, AI answers, Google Maps.</p>
    @endif

    <div class="settings-row" style="margin-top:24px">
        <div><h2>Every week by itself</h2><p class="desc">Each Monday morning the advisor asks the AI assistants your questions again, reads the news and writes new advice.</p></div>
        <div class="settings-panel"><label class="check" style="font-weight:400"><input type="checkbox" wire:model.live="agent" @disabled(! $canManage)> <span>Write new advice every Monday. Your AI account is charged for it.</span></label></div>
    </div>

    <h2 style="margin-top:28px;font-size:15px;font-weight:600">What the search engines changed</h2>
    <p class="hint" style="margin:4px 0 12px">Read every night from the official pages of Google and Bing. For a finished ranking update we compare your clicks per day before and after. Other things can move them too.</p>
    @if ($updates->isEmpty())
        <p class="empty">Nothing has been read yet. It comes tonight, or with the first advice.</p>
    @else
        <div class="table-wrap"><table class="data"><thead><tr><th>News</th><th class="hide-sm">From</th><th>Date</th><th>Your clicks per day</th></tr></thead>
            <tbody>@foreach ($updates as $u)@php $e = $u->effect($days); $day = fn ($d) => str_replace(' ', "\u{a0}", $d->timezone($tz)->format('j M Y')); @endphp<tr wire:key="u-{{ $u->id }}"><td style="min-width:160px"><a href="{{ $u->url }}" target="_blank" rel="noopener" style="font-weight:500">{{ $u->title }}</a></td><td class="hide-sm">{{ \App\Models\SearchUpdate::SOURCES[$u->source] }}</td>
                <td>{{ $day($u->begins_at) }}@if ($u->source === 'ranking') {{ $u->ends_at ? 'to '.$day($u->ends_at) : ', no end date yet' }}@endif</td>
                <td class="num">@if ($e){{ number_format($e['before']) }} to {{ number_format($e['after']) }} ({{ $e['change'] > 0 ? '+' : '' }}{{ $e['change'] }}%)@elseif ($u->source === 'ranking')<span class="meta">{{ $days->isEmpty() ? 'Needs Search Console' : 'Too few days' }}</span>@endif</td></tr>@endforeach</tbody></table></div>
    @endif
</div>
