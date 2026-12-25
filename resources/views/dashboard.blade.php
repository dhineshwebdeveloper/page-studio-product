<x-layouts.app title="Overview">
    @php $pct = (int) round($stepsDone / count($steps) * 100); @endphp
    @php $by = array_column($stages, 'count', 'key'); @endphp
    <div class="title-row">
        <div>
            <h1>{{ $by['to_check'] ? number_format($by['to_check']).' '.str('page')->plural($by['to_check']).' to check' : 'Overview' }}</h1>
            <p class="sub">{{ $stageTotal === 0 ? 'No pages yet. '.(count($steps) - $stepsDone).' setup '.str('step')->plural(count($steps) - $stepsDone).' left.' : number_format($stageTotal).' '.str('page')->plural($stageTotal).' in this workspace, '.number_format($by['live']).' of them live.' }}</p>
        </div>
        @if ($by['to_check'])
            <div><a class="btn primary" href="{{ route('pages', ['stage' => 'to_check']) }}">Read and approve</a></div>
        @else
            @can('team.manage')
                <div><a class="btn primary" href="{{ route('team') }}"><x-icon name="plus" style="width:16px;height:16px"/>Invite people</a></div>
            @endcan
        @endif
    </div>

    <section class="line" aria-labelledby="pipeline-h" style="margin-bottom:var(--gap)">
        <h2 id="pipeline-h" class="sr-only">Pages by stage</h2>
        <div class="line-track" aria-hidden="true">
            @forelse (array_filter($stages, fn ($s) => $s['count']) as $s)<i style="--n:{{ $s['count'] }};--c:var(--s-{{ $s['key'] }});--wait:{{ $loop->index * 90 }}ms"></i>
            @empty<i class="none"></i>
            @endforelse
        </div>
        <div class="pipeline">
            @foreach ($stages as $s)
                <a class="stage {{ $s['count'] ? '' : 'zero' }}" style="--c:var(--s-{{ $s['key'] }})" href="{{ route('pages', ['stage' => $s['key']]) }}">
                    <div class="kpi-label">{{ $s['label'] }}</div>
                    <div class="kpi-value num">{{ number_format($s['count']) }}<small>{{ str('page')->plural($s['count']) }}</small></div>
                    <p class="what">{{ $s['what'] }}</p>
                </a>
            @endforeach
        </div>
    </section>

    <div class="grid top">
        @if ($toCheck !== null)
        <section class="panel" style="grid-column: span 7" aria-labelledby="next-h">
            <header>
                <h2 id="next-h">Waiting for a person</h2>
                <a class="card-link" href="{{ route('pages') }}">All pages</a>
            </header>
            <div class="rows">
                @forelse ($toCheck as $p)
                    @php $must = count($p->mustFix()); @endphp
                    <div class="row">
                        <div class="grow">
                            <a href="{{ route('pages.show', $p) }}" style="font-weight:500">{{ $p->title }}</a>
                            <span class="sub">{{ number_format($p->words) }} words, {{ $p->updated_at->diffForHumans() }}</span>
                        </div>
                        @if ($must)<span class="pill neg">{{ $must }} must fix</span>@else<span class="pill pos">Passed</span>@endif
                        <a class="btn hide-sm" href="{{ route('pages.show', $p) }}">Read</a>
                    </div>
                @empty
                    <p class="empty">Nothing waits for you. Pages the AI has written appear here.</p>
                @endforelse
            </div>
        </section>
        @else
        <section class="panel setup" style="grid-column: span 7" aria-labelledby="setup-h">
            <header>
                <h2 id="setup-h">Set up {{ $workspace->name }}</h2>
                <span class="meta num">{{ $stepsDone }} of {{ count($steps) }} done · {{ $pct }}%</span>
            </header>
            <div class="progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Setup progress"><i style="width:{{ $pct }}%"></i></div>
            <div class="rows" style="margin-top:8px">
                @foreach ($steps as $step)
                    <div class="row">
                        <span class="step-mark {{ $step['done'] ? 'done' : '' }}">@if($step['done'])<x-icon name="check" stroke-width="2.4"/>@endif</span>
                        <div class="grow">
                            <span style="font-weight:500">{{ $step['label'] }}</span>
                            <span class="sub">{{ $step['detail'] }}</span>
                        </div>
                        @if ($step['route'])
                            <a class="btn" href="{{ route($step['route']) }}">{{ $step['action'] }}</a>
                        @else
                            <span class="pill">Next update</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        <div style="grid-column: span 5; display:grid; gap:var(--gap)">
            <section class="panel" aria-labelledby="team-h">
                <header>
                    <h2 id="team-h">Team</h2>
                    <a class="card-link" href="{{ route('team') }}">{{ $memberCount }} {{ str('member')->plural($memberCount) }}{{ $inviteCount ? ", {$inviteCount} invited" : '' }}</a>
                </header>
                <div class="rows">
                    @foreach ($members as $m)
                        <div class="row" style="min-height:44px;padding:6px 0">
                            <x-person :user="$m" :size="28"/>
                            <div class="grow"><span class="truncate" style="display:block">{{ $m->name }}</span></div>
                            <span class="meta">{{ ucfirst($m->pivot->role) }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="panel" aria-labelledby="act-h">
                <header>
                    <h2 id="act-h">Recent activity</h2>
                    <a class="card-link" href="{{ route('activity') }}">View all</a>
                </header>
                <div class="rows">
                    @forelse ($activity as $log)
                        <div class="row" style="min-height:44px;padding:6px 0">
                            <div class="grow">
                                <span style="display:block">{{ $log->description }}</span>
                                <span class="sub">{{ $log->user?->name ?? 'System' }} · {{ $log->created_at->timezone($workspace->timezone)->diffForHumans() }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="empty">Nothing has happened in this workspace yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
