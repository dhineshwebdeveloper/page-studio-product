<div>
    @php $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone; @endphp
    <div class="title-row"><div><h1>Activity</h1><p class="sub">Everything people did in this workspace, newest first. Times in {{ $tz }}.</p></div></div>
    @if ($logs->isEmpty())
        <p class="empty">Nothing has happened in this workspace yet.</p>
    @else
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>What happened</th><th>Who</th><th class="n">When</th></tr></thead>
            <tbody>
            @foreach ($logs as $log)
                <tr>
                    <td>{{ $log->description }}</td>
                    <td style="color:var(--muted)">{{ $log->user?->name ?? 'System' }}</td>
                    <td class="n num" style="color:var(--muted);white-space:nowrap">{{ $log->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div style="margin-top:16px">{{ $logs->links() }}</div>
    @endif
</div>
