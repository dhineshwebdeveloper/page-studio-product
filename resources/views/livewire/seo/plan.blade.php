<div @if ($running) wire:poll.5s @endif>
    <div class="title-row"><div><h1>Content plan</h1><p class="sub">Which pages to make or improve next, planned from real searches.</p></div>
        @if ($canEdit)<button type="button" class="btn primary" wire:click="make" wire:confirm="Let the AI make a plan? Your AI account is charged for it. It takes the place of the open ideas; the ones you decided on stay." @disabled($running || $blocked)>{{ $running ? 'Planning…' : ($counts['open'] ? 'Plan again' : 'Make a plan') }}</button>@endif</div>
    <x-seo.nav on="seo.plan"/>
    @if ($blocked && $canEdit)<p class="hint" style="margin-bottom:12px">{{ $blocked }}</p>@endif
    @if ($error)<p class="notice" role="alert" style="margin-bottom:16px">{{ $error }}</p>@endif
    <div class="filters" role="group" aria-label="Show">
        <button type="button" class="btn {{ $closed ? '' : 'on' }}" aria-pressed="{{ $closed ? 'false' : 'true' }}" wire:click="$set('closed', false)">Open <span class="count num">{{ $counts['open'] }}</span></button>
        <button type="button" class="btn {{ $closed ? 'on' : '' }}" aria-pressed="{{ $closed ? 'true' : 'false' }}" wire:click="$set('closed', true)">Decided <span class="count num">{{ $counts['closed'] }}</span></button>
    </div>
    @forelse ($ideas as $i)
        <article class="fix" wire:key="p-{{ $i->id }}">
            <header><div style="min-width:0"><h2>{{ $i->title }}</h2>@if ($i->url)<a class="meta" style="overflow-wrap:anywhere;text-decoration:underline" href="{{ $i->url }}" target="_blank" rel="noopener nofollow">{{ parse_url($i->url, PHP_URL_PATH) ?: '/' }}</a>@endif</div>
                <span class="pill {{ $i->status === 'done' ? 'pos' : '' }}">{{ ['done' => 'Done', 'dismissed' => 'Not now'][$i->status] ?? ($i->action === 'new' ? 'New page' : 'Improve this page') }}</span></header>
            @if ($i->brief['why'])<p style="margin-top:8px;max-width:75ch">{{ $i->brief['why'] }}</p>@endif
            <p class="meta" style="margin-top:8px">Searches: @foreach ($i->brief['searches'] as $s){{ $s['term'] }}@if ($s['volume']) ({{ number_format($s['volume']) }}@if ($s['place']), place {{ round($s['place']) }}@endif)@endif{{ $loop->last ? '' : ', ' }}@endforeach</p>
            <details style="margin-top:8px"><summary class="text-action">Show the brief</summary>
                <div class="change">@foreach (['sections' => 'Headings', 'questions' => 'Questions to answer', 'facts' => 'Only you know this'] as $k => $l)@if ($i->brief[$k])<div><b>{{ $l }}</b><ul class="reasons">@foreach ($i->brief[$k] as $v)<li>{{ $v }}</li>@endforeach</ul></div>@endif @endforeach</div>
            </details>
            @if ($canEdit)<div class="fix-actions">
                @if ($i->page)<a class="text-action" href="{{ route('pages.show', $i->page) }}">Open the page</a>@elseif ($i->status === 'open' && $i->action === 'new')<a class="btn primary" href="{{ route('pages.new', ['idea' => $i->id]) }}">Start this page</a>@endif
                @if ($i->status === 'open')<button type="button" class="btn" wire:click="decide({{ $i->id }}, 'done')">Mark as done</button><button type="button" class="btn ghost" wire:click="decide({{ $i->id }}, 'dismissed')">Not now</button>
                @else<button type="button" class="btn" wire:click="decide({{ $i->id }}, 'open')">Open again</button>@endif</div>@endif
        </article>
    @empty
        <p class="empty">{{ $closed ? 'Nothing decided yet.' : 'No plan yet. It is made from Search Console, Semrush, Ahrefs and the questions under AI answers, so set up one of them first.' }}</p>
    @endforelse
</div>
