<div @if ($busy || ($latest?->status === 'running' && $latest->created_at->gt(now()->subMinutes(20)))) wire:poll.5s @endif>
    @php $running = $latest?->status === 'running' && $latest->created_at->gt(now()->subMinutes(20)); @endphp
    <div class="title-row">
        <div><h1>SEO</h1><p class="sub">We check your website, we prepare the fixes, you approve them, and we look at the live page to prove they worked.</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($canEdit && $website)<button type="button" class="btn primary" wire:click="check" @disabled($running)>{{ $running ? 'Checking…' : 'Check my website' }}</button>@endif
        </div>
    </div>

    <x-seo.nav on="seo"/>

    @if (! $website)
        <p class="empty"><span>First say which website to check. <a style="text-decoration:underline" href="{{ route('seo.tools') }}">Set the website</a></span></p>
    @else
        @if ($running)<p class="notice" role="status" style="margin-bottom:16px">Reading {{ $latest->url }}. This takes a few minutes; you can leave this page.</p>@endif
        @if ($latest?->status === 'failed')<p class="notice" role="alert" style="margin-bottom:16px">The last check did not finish: {{ $latest->error }}</p>@endif

        @if ($last)
            <div class="kpis">
                @if ($last->score !== null)<div class="kpi"><div class="kpi-label">Website health</div><div class="kpi-value">{{ $last->score }}<small>of 100</small></div></div>@endif
                <div class="kpi"><div class="kpi-label">Pages without errors or warnings</div><div class="kpi-value">{{ number_format($last->good_pages) }}<small>of {{ number_format($last->pages) }}</small></div></div>
                <div class="kpi"><div class="kpi-label">Waiting for approval</div><div class="kpi-value">{{ number_format($tabCounts['approve']) }}</div></div>
                <div class="kpi"><div class="kpi-label">Fixed</div><div class="kpi-value">{{ number_format($tabCounts['done']) }}</div></div>
                @foreach ($last->tools ?? [] as $tool => $n)
                    <div class="kpi"><div class="kpi-label">{{ \App\Seo\SeoTool::NAMES[$tool] ?? $tool }} authority</div><div class="kpi-value">{{ $n['authority'] ?? '–' }}<small>{{ isset($n['domains']) ? number_format($n['domains']).' linking websites' : '' }}</small></div></div>
                @endforeach
            </div>
            @if ($last->summary)<p style="margin-top:16px;max-width:75ch;font-size:15px;line-height:24px">{{ $last->summary }}</p>@endif
            <p class="meta" style="margin-top:12px">Checked {{ $last->finished_at->timezone($tz)->format('j M Y H:i') }}: {{ $last->url }}@unless ($last->is_complete). Only the first {{ number_format($last->pages) }} pages were read.@endunless
                · <button type="button" class="text-action" wire:click="download">Download the report</button></p>
        @elseif (! $running)
            <p class="empty">Nothing has been checked yet. Press "Check my website".</p>
        @endif

        @if ($last || $issues->total())
            <div class="tabs" style="margin-top:24px" role="group" aria-label="Show">
                @foreach (\App\Livewire\Seo\Index::TABS as $key => [$label])
                    <button type="button" wire:click="show('{{ $key }}')" @if ($tab === $key) aria-pressed="true" @else aria-pressed="false" @endif>{{ $label }} <span class="count">{{ $tabCounts[$key] }}</span></button>
                @endforeach
            </div>

            @if ($tab === 'open' && $canEdit && $issues->isNotEmpty())
                <div class="bar-row">
                    @if ($blocked)<p class="hint" style="margin:0 0 8px">For titles, texts and images: {{ $blocked }} <a href="{{ route(\App\Writing\WriteQueue::fix()[0]) }}" style="text-decoration:underline">{{ \App\Writing\WriteQueue::fix()[1] }}</a></p>@endif
                    <button type="button" class="btn primary" wire:click="prepareAll" wire:confirm="Prepare up to 25 fixes? Titles, texts and image descriptions are written on your AI account. Links are changed without the AI. Nothing goes online before it is approved.">Prepare the fixes</button>
                </div>
            @elseif ($tab === 'approve' && $canApprove && count($seen) > 1)
                <div class="bar-row"><button type="button" class="btn primary" wire:click="approveShown" wire:confirm="Put these {{ count($seen) }} fixes online now?">Approve these {{ count($seen) }}</button></div>
            @elseif ($tab === 'approve' && ! $canApprove && $issues->isNotEmpty())
                <p class="hint">The owner or an admin approves these.</p>
            @endif

            @forelse ($issues as $i)
                <article class="fix" wire:key="i-{{ $i->id }}">
                    <header>
                        <div style="min-width:0">
                            <h2>{{ $i->heading() }}</h2>
                            <a class="meta" style="overflow-wrap:anywhere;text-decoration:underline;text-underline-offset:3px" href="{{ $i->url }}" target="_blank" rel="noopener nofollow">{{ $i->path() }}</a>
                        </div>
                        @if ($i->status === 'fixed')<span class="pill pos">Fixed and checked</span>
                        @elseif ($i->status === 'watching')<span class="pill pos">Online and checked</span>
                        @elseif ($i->status === 'checking')<span class="pill warn">Checking the live page</span>
                        @elseif ($i->status === 'applying')<span class="pill warn">Going online</span>
                        @elseif ($i->status === 'preparing')<span class="pill warn">Being prepared</span>
                        @else<span class="pill {{ ['error' => 'neg', 'warning' => 'warn'][$i->level] ?? '' }}">{{ ucfirst($i->level) }}</span>@endif
                    </header>
                    <ul class="reasons">@foreach ($i->problems as $p)<li>{{ $p['text'] }}</li>@endforeach</ul>
                    @if ($i->kind === 'audit' && count($i->details['urls'] ?? []) > 1)<p class="meta" style="overflow-wrap:anywhere">Also: {{ implode(', ', array_slice($i->details['urls'], 1, 4)) }}</p>@endif

                    @if ($i->proposal && $tab !== 'ignored')
                        <div class="change">
                            @if ($i->kind === 'snippet')
                                @foreach (['before' => 'Now', 'after' => 'New'] as $side => $label)
                                    <div class="{{ $side }}"><b>{{ $tab === 'done' && $side === 'before' ? 'Before' : $label }}</b>
                                        <p class="t">{{ $i->proposal[$side]['title'] ?: 'No title' }}</p><p>{{ $i->proposal[$side]['description'] ?: 'No description' }}</p></div>
                                @endforeach
                            @elseif ($i->kind === 'schema')
                                <div class="after" style="grid-column:1/-1"><b>New on the home page, not visible to visitors</b><ul class="reasons">@foreach (['Kind' => \App\Seo\Company::TYPES[$i->proposal['after']['@type']] ?? '', 'Name' => $i->proposal['after']['name'], 'Address of the website' => $i->proposal['after']['url'] ?? '', 'Phone' => $i->proposal['after']['telephone'] ?? '', 'Address' => implode(', ', array_diff_key($i->proposal['after']['address'] ?? [], ['@type' => 1])), 'Profiles' => implode(', ', $i->proposal['after']['sameAs'] ?? [])] as $l => $v)@if ($v)<li>{{ $l }}: {{ $v }}</li>@endif @endforeach</ul></div>
                            @elseif (isset($i->proposal['images']))
                                <div class="after" style="grid-column:1/-1"><b>{{ $tab === 'done' ? 'Texts of the images' : 'New texts for these images' }}</b><ul class="alts">@foreach ($i->proposal['images'] as $m)<li><img src="{{ $m['src'] }}" alt="" loading="lazy" referrerpolicy="no-referrer"><span>{{ $m['alt'] }}</span></li>@endforeach</ul></div>
                            @elseif (isset($i->proposal['edits']))
                                <div class="after" style="grid-column:1/-1"><b>{{ $tab === 'done' ? 'Changed' : 'Will change' }}</b><ul class="reasons">@foreach ($i->proposal['edits'] as $e)
                                    <li>@if (! isset($e['from']))On {{ parse_url($e['on'], PHP_URL_PATH) ?: '/' }}: the words "{{ $e['text'] }}" become a link to {{ parse_url($e['to'], PHP_URL_PATH) ?: '/' }}
                                        @elseif ($e['to'])The link to {{ parse_url($e['from'], PHP_URL_PATH) }} goes to {{ parse_url($e['to'], PHP_URL_PATH) ?: '/' }}
                                        @else The link to {{ parse_url($e['from'], PHP_URL_PATH) }} is taken out, its words stay.@endif</li>@endforeach</ul></div>
                            @else
                                @foreach (['before' => 'Now', 'after' => 'New'] as $side => $label)
                                    @php $text = \App\Seo\Fixer::flat($i->proposal[$side]['sections']); @endphp
                                    <details class="{{ $side }}" @if ($side === 'after' && $tab === 'approve') open @endif><summary>{{ $tab === 'done' && $side === 'before' ? 'Before' : $label }}, {{ number_format(count(preg_split('/\s+/u', trim($text)))) }} words</summary><div class="long">{{ $text }}</div></details>
                                @endforeach
                            @endif
                        </div>
                        @if ($i->status === 'proposed')@foreach ($i->proposal['notes'] as $n)<p class="hint" style="color:var(--warning);margin-top:8px">{{ isset($i->proposal['edits']) || isset($i->proposal['images']) ? '' : 'Your page type\'s rule: ' }}{{ $n }}</p>@endforeach @endif
                    @endif

                    @if ($i->error)<p class="hint" @if (! in_array($i->status, \App\Models\SeoIssue::BUSY)) style="color:var(--negative)" role="alert" @endif>{{ $i->error }}@if (in_array($i->status, \App\Models\SeoIssue::BUSY)) We look again shortly.@endif</p>@endif
                    @if ($i->status === 'watching')
                        @php $was = $i->result['google_before']['position'] ?? $i->result['place_before'] ?? null; $now = $i->result['now']['position'] ?? $i->result['place_now'] ?? null; @endphp
                        <p class="hint">Google needs a few weeks to react.@if ($was) Place {{ round($was, 1) }} before the change{{ $now ? ', '.round($now, 1).' now' : '' }}.@endif</p>
                    @endif
                    @if ($i->verified_at && $i->approver)<p class="meta">Approved by {{ $i->approver->name }}, seen on the live page {{ $i->verified_at->timezone($tz)->format('j M H:i') }}.</p>@endif

                    @if ($i->status === 'open' && ! isset($fixable[$i->id]))<p class="hint">{{ $i->advice() }}</p>@endif
                    <div class="fix-actions">
                        @if ($i->status === 'proposed' && $canApprove)<button type="button" class="btn primary" wire:click="approve({{ $i->id }})" wire:loading.attr="disabled" wire:target="approve({{ $i->id }})">Approve and put online</button>@endif
                        @if ($canEdit && in_array($i->status, ['open', 'proposed']))
                            @if (isset($fixable[$i->id]))<button type="button" class="btn" wire:click="prepare({{ $i->id }})" @disabled($blocked && in_array($i->kind, \App\Seo\Kinds::WITH_AI))>{{ in_array($i->kind, \App\Seo\Kinds::WITH_AI) ? ($i->status === 'proposed' ? 'Write another' : 'Let the AI fix it') : ($i->status === 'proposed' ? 'Look again' : 'Prepare the fix') }}</button>@endif
                            <button type="button" class="btn ghost" wire:click="ignore({{ $i->id }})">Leave it</button>
                        @endif
                        @if ($i->status === 'ignored' && $canEdit)<button type="button" class="btn" wire:click="reopen({{ $i->id }})">Take it up again</button>@endif
                        @if ($i->page)<a class="text-action" href="{{ route('pages.show', $i->page) }}">Open the page</a>@endif
                        @if ($canApprove && isset($i->result['undo']) && in_array($i->status, ['fixed', 'watching', 'proposed']))<button type="button" class="text-action" wire:click="undo({{ $i->id }})" wire:confirm="Put back what was there before?">Put the old one back</button>@endif
                    </div>
                </article>
            @empty
                <p class="empty">{{ ['approve' => $preparing ? "$preparing ".str('fix')->plural($preparing).' being prepared. They appear here by themselves.' : 'Nothing waits for approval.', 'open' => 'No open problems.', 'done' => 'Nothing was fixed yet.', 'ignored' => 'Nothing was left alone.'][$tab] }}
                    @if ($tab === 'approve' && $stuck) {{ $stuck }} {{ $stuck === 1 ? 'fix' : 'fixes' }} could not be prepared; the reason stands <button type="button" class="text-action" style="text-decoration:underline" wire:click="$set('tab', 'open')">under each problem</button>.@endif</p>
            @endforelse
            <div style="margin-top:16px">{{ $issues->links() }}</div>
        @endif
        @unless ($hasTools)<p class="hint" style="margin-top:20px">Connect Semrush or Ahrefs to also see the searches where you are close to the top. <a href="{{ route('seo.tools') }}" style="text-decoration:underline">Connect a tool</a></p>@endunless
    @endif
</div>
