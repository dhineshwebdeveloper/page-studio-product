<x-layouts.app title="Overview">
    @php $pct = (int) round($stepsDone / count($steps) * 100); @endphp
    <div class="title-row">
        <div>
            <h1>Overview</h1>
            <p class="sub">{{ $stageTotal === 0 ? 'No pages yet. '.(count($steps) - $stepsDone).' setup steps left before the first page can be written.' : number_format($stageTotal).' pages in this workspace.' }}</p>
        </div>
        @can('team.manage')
            <a class="btn primary" href="{{ route('team') }}"><x-icon name="plus" style="width:14px;height:14px"/>Invite people</a>
        @endcan
    </div>

    <section aria-labelledby="pipeline-h" style="margin-bottom:var(--gap)">
        <h2 id="pipeline-h" class="sr-only">Pages by stage</h2>
        <div class="pipeline">
            @foreach ($stages as $s)
                <div class="stage">
                    <div class="kpi-label">{{ $s['label'] }}</div>
                    <div class="kpi-value num">{{ number_format($s['count']) }}<small>{{ str('page')->plural($s['count']) }}</small></div>
                    <div class="bar"><i style="width:{{ $stageTotal ? round($s['count'] / $stageTotal * 100, 1) : 0 }}%"></i></div>
                    <p class="what">{{ $s['what'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <div class="grid top">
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
