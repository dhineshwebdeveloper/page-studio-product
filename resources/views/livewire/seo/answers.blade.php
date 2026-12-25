<div @if ($running) wire:poll.5s @endif>
    @php
        $hit = fn ($a) => $a->named || $a->linked;
        $path = fn ($u) => parse_url($u, PHP_URL_PATH) ?: '/';
        $places = $now->pluck('sources')->flatten()->countBy()->sortDesc()->take(12);
    @endphp
    <div class="title-row"><div><h1>AI answers</h1><p class="sub">Whether ChatGPT, Claude and Google name you when a customer asks them.</p></div>
        @if ($canEdit && $saved && $assistants->isNotEmpty())<button type="button" class="btn primary" wire:click="ask" @disabled($running || $blocked) wire:confirm="Ask {{ $assistants->implode(' and ') }} {{ count($saved) }} {{ str('question')->plural(count($saved)) }} now? Your AI accounts are charged for the web searches and the text.">{{ $running ? 'Asking…' : 'Ask now' }}</button>@endif</div>
    <x-seo.nav on="seo.ai"/>
    @if ($error)<p class="notice" role="alert" style="margin-bottom:16px">{{ $error }}</p>@endif
    @if ($running)<p class="notice" role="status" style="margin-bottom:16px">The AI is at work. This can take a few minutes; you can leave this page.</p>@endif
    @if ($assistants->isEmpty())<p class="notice" style="margin-bottom:16px">To ask an assistant, add a key of OpenAI (ChatGPT) or Anthropic (Claude) under <a href="{{ route('settings.ai') }}" style="text-decoration:underline">AI keys</a>.</p>@endif

    @if ($now->isNotEmpty())
        <div class="kpis">
            @foreach ($now->groupBy('provider') as $p => $g)
                @php $was = $before->where('provider', $p); @endphp
                <div class="kpi"><div class="kpi-label">{{ \App\Livewire\Seo\Answers::NAMES[$p] ?? $p }} names you</div><div class="kpi-value">{{ $g->filter($hit)->count() }} of {{ $g->count() }}@if ($was->isNotEmpty())<small>{{ $was->filter($hit)->count() }} of {{ $was->count() }} the time before</small>@endif</div></div>
            @endforeach
        </div>
        <p class="hint" style="margin:8px 0 20px">Asked on {{ $now[0]->asked_at->timezone($tz)->format('j M Y') }} through the official interfaces, with web search. What a person sees in the app can differ, and answers change from one time to the next: look at the trend.</p>
        <div class="table-wrap"><table class="data"><thead><tr><th>Question</th><th>Assistant</th><th>You</th><th class="hide-sm">Competitors named</th></tr></thead>
            <tbody>@foreach ($now as $a)<tr wire:key="a-{{ $a->id }}"><td style="min-width:180px"><details><summary style="cursor:pointer">{{ $a->question }}</summary><p style="white-space:pre-line;margin-top:8px;max-width:70ch;overflow-wrap:anywhere">{{ $a->answer }}</p>@if ($a->sources)<p class="meta" style="margin-top:8px;overflow-wrap:anywhere">Sources: {{ implode(', ', $a->sources) }}</p>@endif</details></td>
                <td>{{ \App\Livewire\Seo\Answers::NAMES[$a->provider] ?? $a->provider }}</td><td><span class="pill {{ $hit($a) ? 'pos' : '' }}">{{ $a->named ? ($a->linked ? 'Named and linked' : 'Named') : ($a->linked ? 'Used as source' : 'Not named') }}</span></td><td class="hide-sm" style="overflow-wrap:anywhere">{{ implode(', ', $a->rivals) ?: 'None' }}</td></tr>@endforeach</tbody></table></div>
        <div class="report-two">
            @if ($places->isNotEmpty())<section><h2>Where the assistants look</h2><ul class="report-list">@foreach ($places as $domain => $n)<li><b style="overflow-wrap:anywhere">{{ $domain }}</b><span>{{ $n }} {{ str('answer')->plural($n) }}</span></li>@endforeach</ul><p class="hint" style="margin-top:8px">A true entry or article about you on these websites helps more than anything on your own page.</p></section>@endif
            @if ($now->contains(fn ($a) => ! $hit($a)))<section><h2>Questions without you</h2><p>The next <a href="{{ route('seo.plan') }}" style="text-decoration:underline">content plan</a> takes in every question where no assistant names you, and plans a page that answers it.</p></section>@endif
        </div>
    @endif

    <div class="settings-row" @if ($now->isEmpty()) style="padding-top:0" @endif>
        <div><h2>Google's AI answers</h2><p class="desc">How often Google showed your website in AI Overviews and AI Mode in the last 28 days. The numbers come from Search Console.</p></div>
        <div class="settings-panel">
            @if ($google?->ai)
                <p><b class="num" style="font-size:20px">{{ number_format($google->ai['impressions']) }}</b> times shown, {{ number_format($google->ai['clicks']) }} {{ str('click')->plural($google->ai['clicks']) }}</p>
                <p class="meta">{{ number_format($google->ai['prev_impressions']) }} times shown and {{ number_format($google->ai['prev_clicks']) }} {{ str('click')->plural($google->ai['prev_clicks']) }} in the 28 days before.</p>
                @if ($google->ai['pages'])<ul class="report-list" style="margin-top:10px">@foreach ($google->ai['pages'] as $p)<li><b style="overflow-wrap:anywhere">{{ $path($p['url']) }}</b><span>{{ number_format($p['impressions']) }} times shown</span></li>@endforeach</ul>@endif
            @else
                <p>{{ $google?->property ? 'Google has not given us these numbers yet. They are read every night.' : 'Search Console is not connected.' }} @unless ($google?->property)<a href="{{ route('google') }}" style="text-decoration:underline">Connect it</a>@endunless</p>
            @endif
        </div>
    </div>

    @if ($canEdit)
        <form class="settings-row" wire:submit="save">
            <div><h2>Questions</h2><p class="desc">What a customer asks who does not know you yet. Leave your own name out, or the answer always names you.</p><p class="desc">Each question costs one or more web searches on your AI account, at both companies about 1 US cent each, and the text.</p></div>
            <div class="settings-panel">
                <div class="field"><label for="q">Questions</label><textarea id="q" class="input" rows="8" wire:model="questions" placeholder="Who repairs boilers in Leeds on a Sunday?&#10;What does a new boiler cost with fitting?" @disabled($running) @error('questions') aria-invalid="true" @enderror></textarea>@error('questions')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint">Up to {{ \App\Seo\AiAnswers::QUESTIONS }}, one per line.</p></div>
                <div class="actions"><button type="button" class="btn" wire:click="suggest" @disabled($running || $blocked) @if ($saved) wire:confirm="Let the AI write new questions? They take the place of these." @endif>Let the AI suggest them</button><button type="submit" class="btn primary" @disabled($running)>Save</button></div>
            </div>
        </form>
    @endif
</div>
