<div class="report">
    @php $path = fn ($u) => parse_url($u, PHP_URL_PATH) ?: '/'; $diff = \App\Seo\ReportData::change(...); @endphp
    <div class="title-row"><div><h1>SEO report</h1><p class="sub">{{ $workspace->name }}, {{ now($tz)->format('j F Y') }}</p></div>
        <button type="button" class="btn primary no-print" onclick="window.print()">Print or save as PDF</button></div>
    <x-seo.nav on="seo.report"/>
    @if (! $last)
        <p class="empty"><span>Nothing has been checked yet. <a href="{{ route('seo') }}" style="text-decoration:underline">Check your website</a></span></p>
    @else
        <div class="kpis">
            @if ($last->score !== null)<div class="kpi"><div class="kpi-label">Website health</div><div class="kpi-value">{{ $last->score }}<small>of 100</small></div></div>@endif
            <div class="kpi"><div class="kpi-label">Problems solved in 30 days</div><div class="kpi-value">{{ number_format($done->count()) }}</div></div>
            @if ($now)
                <div class="kpi"><div class="kpi-label">Clicks from Google, 28 days</div><div class="kpi-value">{{ number_format($now['clicks']) }}@if ($before && $diff($now['clicks'], $before['clicks']) !== null)<small>{{ $diff($now['clicks'], $before['clicks']) }}</small>@endif</div></div>
                <div class="kpi"><div class="kpi-label">Seen in Google, 28 days</div><div class="kpi-value">{{ number_format($now['impressions']) }}@if ($before && $diff($now['impressions'], $before['impressions']) !== null)<small>{{ $diff($now['impressions'], $before['impressions']) }}</small>@endif</div></div>
            @endif
        </div>
        <p class="hint" style="margin-top:8px">Health is our own score: 100 means the check found nothing. Google does not use it.</p>
        @if ($last->summary)<p style="margin-top:16px;max-width:75ch;font-size:15px;line-height:24px">{{ $last->summary }}</p>@endif
        <div class="report-two">
            @if ($days->count() > 1)<x-line-chart title="Clicks from Google per day" :points="$days->map(fn ($d) => [$d->day->format('j M'), $d->clicks])->all()"/>@endif
            @if ($scores->count() > 1)<x-line-chart title="Website health" :max="100" :points="$scores->map(fn ($s) => [$s->finished_at->timezone($tz)->format('j M'), $s->score])->all()"/>@endif
        </div>
        @if ($days->isEmpty())<p class="hint no-print"><a href="{{ route('google') }}" style="text-decoration:underline">Connect Search Console</a> to show visitors from Google here.</p>@endif

        <div class="report-two">
            <section><h2>Solved in the last 30 days</h2>
                <ul class="report-list">@forelse ($done->take(15) as $i)<li><b>{{ $i->heading() }}</b><span>{{ $path($i->url) }}</span></li>@empty<li>Nothing yet.</li>@endforelse</ul>
                @if ($done->count() > 15)<p class="meta">And {{ $done->count() - 15 }} more.</p>@endif</section>
            <section><h2>Next</h2>
                <ul class="report-list">@forelse ($open as $i)<li><b>{{ $i->heading() }}</b><span>{{ $path($i->url) }}: {{ $i->problems[0]['text'] ?? '' }}</span></li>@empty<li>No errors or warnings are open.</li>@endforelse</ul></section>
            @if ($winning->isNotEmpty())<section><h2>Pages with more visitors</h2><ul class="report-list">@foreach ($winning as $r)<li><b>{{ $path($r->url) }}</b><span>{{ number_format($r->prev_clicks) }} to {{ number_format($r->clicks) }} clicks in 28 days</span></li>@endforeach</ul></section>@endif
            @if ($losing->isNotEmpty())<section><h2>Pages with fewer visitors</h2><ul class="report-list">@foreach ($losing as $r)<li><b>{{ $path($r->url) }}</b><span>{{ number_format($r->prev_clicks) }} to {{ number_format($r->clicks) }} clicks in 28 days</span></li>@endforeach</ul></section>@endif
            @if ($tracked->isNotEmpty())<section><h2>Searches you follow</h2><ul class="report-list">@foreach ($tracked as $k)<li><b>{{ $k->term }}</b><span>Place {{ $k->position }}</span></li>@endforeach</ul></section>@endif
            @if ($ai || $answers->isNotEmpty())<section><h2>AI answers</h2><ul class="report-list">@if ($ai)<li><b>Google</b><span>Shown {{ number_format($ai['impressions']) }} times in its AI answers in 28 days, {{ number_format($ai['prev_impressions']) }} in the 28 days before</span></li>@endif @foreach ($answers->groupBy('provider') as $p => $g)<li><b>{{ \App\Livewire\Seo\Answers::NAMES[$p] ?? $p }}</b><span>Named you in {{ $g->filter(fn ($a) => $a->named || $a->linked)->count() }} of {{ $g->count() }} answers</span></li>@endforeach</ul></section>@endif
            @if ($maps->isNotEmpty())<section><h2>Google Maps</h2><ul class="report-list">@foreach ($maps as $m)<li><b>{{ $m['now']->term }}</b><span>Among the first three from {{ $m['now']->top() }} of 9 points{{ $m['before'] ? ', '.$m['before']->top().' the time before' : '' }}</span></li>@endforeach</ul></section>@endif
        </div>
        <p class="meta" style="margin-top:24px">Website checked {{ $last->finished_at->timezone($tz)->format('j M Y H:i') }}: {{ $last->url }}, {{ number_format($last->pages) }} pages.</p>
    @endif
</div>
