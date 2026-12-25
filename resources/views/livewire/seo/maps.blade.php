<div @if ($running) wire:poll.5s @endif>
    <div class="title-row"><div><h1>Google Maps</h1><p class="sub">Where you stand when people near you search in Google Maps, and whether your Business Profile is right.</p></div>
        @if ($canEdit && $hasKey && $place && $ranks->isNotEmpty())<button type="button" class="btn primary" wire:click="measure" @disabled($running)>{{ $running ? 'Measuring…' : 'Measure now' }}</button>@endif</div>
    <x-seo.nav on="seo.maps"/>
    @if ($error)<p class="notice" role="alert" style="margin-bottom:16px">{{ $error }}</p>@endif
    @if ($running)<p class="notice" role="status" style="margin-bottom:16px">Asking Google from nine points around you. This takes a minute or two.</p>@endif

    @if ($hasKey && $place)
        @if ($ranks->isNotEmpty())
            <div class="map-terms">
                @foreach ($ranks as $r)
                    @php $now = $r['now']; $before = $r['before']?->top(); @endphp
                    <section wire:key="m-{{ $now->id }}"><h2 style="font-size:15px;font-weight:600">{{ $now->term }}</h2>
                        <table class="map-grid" aria-label="Place for {{ $now->term }} from nine points, north at the top">@foreach (array_chunk($now->ranks, 3) as $line)<tr>@foreach ($line as $n)<td class="num {{ $n === null ? '' : ($n <= 3 ? 'top' : ($n <= 10 ? 'near' : '')) }}">{{ $n ?? '20+' }}</td>@endforeach</tr>@endforeach</table>
                        <p class="meta">Among the first three from {{ $now->top() }} of 9 points{{ $before !== null ? ", $before the time before" : '' }}. Points {{ $now->km }} km apart, {{ $now->created_at->timezone($tz)->format('j M Y') }}.</p></section>
                @endforeach
            </div>
            <p class="hint" style="margin-top:16px;max-width:75ch">The middle is your company, north is at the top. 1 to 3 are the places Google shows first. The numbers come from Google's official interface; what one person sees in the app can differ. Measured again every Monday.</p>
        @elseif (! $running)
            <p class="empty">Nothing was measured yet. Write your searches below.</p>
        @endif

        <div class="settings-row" style="margin-top:24px">
            <div><h2>Your Business Profile</h2><p class="desc">We read what Google shows about you and compare it with your details under SEO, Settings. Google does not allow keeping it, so it is read anew each time. Each look counts against your Google quota.</p></div>
            <div class="settings-panel">
                @if ($profile)
                    <p><b>{{ $profile['name'] }}</b></p>
                    <p class="meta">{{ $profile['rating'] !== null ? "Rated {$profile['rating']} by ".number_format($profile['reviews']).' '.str('person')->plural($profile['reviews']) : 'No ratings yet' }}. Source: Google Maps.</p>
                    <ul class="checks" style="margin:10px 0">@foreach ($profile['points'] as $p)<li><b style="color:var({{ $p['ok'] ? '--positive' : '--warning' }})">{{ $p['ok'] ? 'Right' : 'Look at' }}</b><span>{{ $p['text'] }}</span></li>@endforeach</ul>
                    <p class="hint">Change your profile at <a href="https://business.google.com" target="_blank" rel="noopener" style="text-decoration:underline">business.google.com</a>.@if ($profile['link']) <a href="{{ $profile['link'] }}" target="_blank" rel="noopener" style="text-decoration:underline">See it in Google Maps</a>@endif</p>
                @endif
                @if ($canEdit)<div class="actions"><button type="button" class="btn" wire:click="look" wire:loading.attr="disabled" wire:target="look">{{ $profile ? 'Look again' : 'Look at my profile' }}</button></div>@endif
            </div>
        </div>
        @if ($canEdit)
            <form class="settings-row" wire:submit="saveTerms">
                <div><h2>Searches</h2><p class="desc">What a customer types in Google Maps. Leave the city out: Google looks around the person.</p></div>
                <div class="settings-panel">
                    <div class="field"><label for="m-terms">Searches</label><textarea id="m-terms" class="input" rows="4" wire:model="terms" placeholder="boiler repair&#10;plumber" @error('terms') aria-invalid="true" @enderror></textarea>@error('terms')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint">Up to {{ \App\Seo\MapCheck::TERMS }}, one per line.</p></div>
                    <div class="field"><label for="m-km">Distance between the points</label><select id="m-km" class="input" wire:model.number="km">@foreach (\App\Seo\MapCheck::KM as $n)<option value="{{ $n }}">{{ $n }} km</option>@endforeach</select></div>
                    <div class="actions"><button type="submit" class="btn primary" @disabled($running)>Save and measure</button></div>
                </div>
            </form>
        @endif
    @endif

    @if ($canManage && $hasKey)
        <form class="settings-row" wire:submit="find" @unless ($place) style="padding-top:0" @endunless>
            <div><h2>{{ $place ? 'Another company' : 'Your company' }}</h2><p class="desc">{{ $place ? 'A company is chosen. Choosing another one deletes the places measured so far.' : 'Find your company as Google Maps shows it.' }}</p></div>
            <div class="settings-panel">
                <div class="field"><label for="m-q">Name and city</label><input id="m-q" class="input" wire:model="query" @error('query') aria-invalid="true" @enderror>@error('query')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                @if ($found)<p class="meta">From Google Maps:</p><ul style="margin-bottom:12px">@foreach ($found as $i => $f)<li style="display:flex;gap:12px;align-items:center;justify-content:space-between;padding:8px 0"><span><b style="font-weight:500">{{ $f['name'] }}</b><br><span class="meta">{{ $f['address'] ?: 'Address hidden' }}</span></span><button type="button" class="btn" wire:click="choose({{ $i }})">This is us</button></li>@endforeach</ul>@endif
                <div class="actions"><button type="submit" class="btn {{ $place ? '' : 'primary' }}" wire:loading.attr="disabled" wire:target="find">Find</button></div>
            </div>
        </form>
    @endif
    @if ($canManage)
        <form class="settings-row" wire:submit="saveKey" @unless ($hasKey) style="padding-top:0" @endunless>
            <div><h2>Google Maps key</h2>
                <ol class="desc" style="list-style:decimal;padding-left:18px;display:grid;gap:6px;margin-top:8px"><li>In the <a href="https://console.cloud.google.com/apis/library/places.googleapis.com" target="_blank" rel="noopener" style="text-decoration:underline">Google Cloud console</a> turn on "Places API (New)". Google asks for a payment method.</li><li>Under Credentials make an API key and allow it only for this API.</li></ol>
                <p class="desc">Each search you measure is nine calls of the cheapest kind Google has (place IDs only). Finding your company and reading your profile cost more per call. See the prices of the Places API at Google.</p></div>
            <div class="settings-panel">
                <div class="field"><label for="m-key">{{ $hasKey ? 'Replace the key' : 'Key' }}</label><input id="m-key" type="password" class="input mono" wire:model="key" autocomplete="off" @error('key') aria-invalid="true" @enderror>@error('key')<p class="error" role="alert">{{ $message }}</p>@enderror @if ($hasKey)<p class="hint">A key is saved, encrypted.</p>@endif</div>
                <div class="actions">@if ($hasKey)<button type="button" class="btn danger" wire:click="removeKey" wire:confirm="Remove the Google Maps key?">Remove</button>@endif<button type="submit" class="btn {{ $hasKey ? '' : 'primary' }}" wire:loading.attr="disabled" wire:target="saveKey">Check and save</button></div>
            </div>
        </form>
    @elseif (! $hasKey || ! $place)
        <p class="empty">The owner or an admin sets this up.</p>
    @endif
</div>
