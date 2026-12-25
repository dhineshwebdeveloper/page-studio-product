<div @if ($watch) wire:poll.10s @endif>
    @php $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone; @endphp
    <div class="title-row">
        <div>
            <h1>Google results</h1>
            <p class="sub">
                @if ($google->synced_at){{ number_format($sums->clicks) }} clicks and {{ number_format($sums->impressions) }} views in Google in 28 days, for {{ number_format($sums->pages) }} online {{ str('page')->plural($sums->pages) }}. Updated {{ $google->synced_at->timezone($tz)->format('j M Y, H:i') }}.
                @else How your online pages do in Google Search, and how fast they open on a phone.@endif
            </p>
        </div>
        @if ($canEdit)
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @if ($google->speed_key)<button type="button" class="btn" wire:click="checkSpeed" wire:loading.attr="disabled">Measure speed</button>@endif
                @if ($google->property)<button type="button" class="btn primary" wire:click="refreshResults" wire:loading.attr="disabled">Update results</button>@endif
            </div>
        @endif
    </div>
    @if ($google->last_error)<p class="notice" role="alert" style="margin-bottom:16px">The last update failed. {{ $google->last_error }}</p>@endif

    @if ($pages->isEmpty())
        <p class="empty">No pages are online yet. Published pages appear here.</p>
    @else
        <div class="filters"><label class="sr-only" for="g-sort">Order</label>
            <select id="g-sort" class="input" wire:model.live="sort"><option value="impressions">Most views first</option><option value="clicks">Most clicks first</option><option value="position">Best position first</option><option value="speed_score">Slowest first</option></select></div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Page</th><th class="n">Clicks</th><th class="n">Views</th><th class="n hide-sm">Position</th><th class="n hide-sm">Speed</th></tr></thead>
                <tbody>
                @foreach ($pages as $p)
                    @php $advice = \App\Search\SearchResults::advice($p); @endphp
                    <tr wire:key="g-{{ $p->id }}">
                        <td>
                            <a href="{{ route('pages.show', $p) }}" style="font-weight:500">{{ $p->title }}</a>
                            @if ($advice)<span class="sub" style="color:var(--warning)">{{ $advice }}</span>@endif
                            @if ($p->queries)<span class="sub">Searches: {{ collect($p->queries)->pluck('q')->implode(', ') }}</span>@endif
                            @if ($p->speed_error)<span class="sub" style="color:var(--negative)">Speed: {{ $p->speed_error }}</span>@endif
                        </td>
                        <td class="n num">{{ $p->clicks === null ? '—' : number_format($p->clicks) }}</td>
                        <td class="n num">{{ $p->impressions === null ? '—' : number_format($p->impressions) }}</td>
                        <td class="n num hide-sm">{{ $p->position ?? '—' }}</td>
                        <td class="n num hide-sm">@if ($p->speed_score === null)—@else{{ $p->speed_score }}<span class="sub" style="white-space:nowrap">{{ $p->speed['lcp'] ?? '' }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top:8px">Position is the average place in Google. Speed is Google's score from 0 to 100 on a phone; the time below it is when the main content shows.</p>
        <div style="margin-top:16px">{{ $pages->links() }}</div>
    @endif

    @if ($canManage)
    <div class="settings-row" style="margin-top:32px">
        <div>
            <h2>Search Console</h2>
            <ol class="desc" style="list-style:decimal;padding-left:18px;display:grid;gap:6px;margin-top:8px">
                <li>In <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener" style="text-decoration:underline">Google Cloud</a> turn on the Search Console API.</li>
                <li>Create a service account and download a key for it as JSON.</li>
                <li>In Search Console open Settings, Users and permissions, and add the email of the service account.</li>
                <li>Paste the content of the file here.</li>
            </ol>
        </div>
        <div class="settings-panel">
            @if ($google->client_email)
                <p class="meta" style="overflow-wrap:anywhere;margin-bottom:12px">Connected as {{ $google->client_email }}</p>
                <div class="field">
                    <label for="g-prop">Property</label>
                    <select id="g-prop" class="input" wire:change="setProperty($event.target.value)" @disabled(! $google->properties)>
                        @unless ($google->property)<option value="" disabled selected>Choose</option>@endunless
                        @foreach ($google->properties ?? [] as $prop)<option value="{{ $prop }}" @selected($prop === $google->property)>{{ $prop }}</option>@endforeach
                    </select>
                    @error('property')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @unless ($google->properties)<p class="hint">Add the email above as a user in Search Console, then look again.</p>@endunless
                </div>
                <div style="margin:8px 0 20px"><button type="button" class="text-action" wire:click="refreshProperties">Look for properties again</button></div>
            @endif
            <form wire:submit="connect">
                <div class="field"><label for="g-file">{{ $google->client_email ? 'Replace the key file' : 'Key file' }}</label><textarea id="g-file" class="input mono" rows="4" wire:model="keyFile" autocomplete="off" spellcheck="false" placeholder='{"type": "service_account", …}' @error('keyFile') aria-invalid="true" @enderror></textarea>@error('keyFile')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                <div class="actions"><button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="connect">Check and connect</button></div>
            </form>
        </div>
    </div>
    <div class="settings-row">
        <div><h2>Page speed</h2><p class="desc">Google measures pages for free with a <a href="https://developers.google.com/speed/docs/insights/v5/get-started" target="_blank" rel="noopener" style="text-decoration:underline">PageSpeed key</a>.</p></div>
        <form class="settings-panel" wire:submit="saveSpeedKey">
            <div class="field"><label for="g-speed">{{ $google->speed_key ? 'Replace the key' : 'Key' }}</label><input id="g-speed" type="password" class="input mono" wire:model="speedKey" autocomplete="off" @error('speedKey') aria-invalid="true" @enderror>@error('speedKey')<p class="error" role="alert">{{ $message }}</p>@enderror @if ($google->speed_key)<p class="hint">A key is saved.</p>@endif</div>
            <div class="actions">@if ($google->exists)<button type="button" class="btn danger" wire:click="disconnect" wire:confirm="Remove both Google keys? The numbers already read stay.">Remove keys</button>@endif<button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="saveSpeedKey">Check and save</button></div>
        </form>
    </div>
    @endif
</div>
