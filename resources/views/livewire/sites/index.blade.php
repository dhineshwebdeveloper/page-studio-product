<div>
    @php $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone; @endphp
    <div class="title-row"><div><h1>Websites</h1><p class="sub">Where approved pages are published. Only the owner and admins can publish.</p></div></div>

    <div class="settings-row">
        <div><h2>Connected</h2><p class="desc">New pages go to the main website. A page that is online stays where it is.</p></div>
        <div class="settings-panel">
            @if ($newSecret)
                <div class="notice ok" style="margin-bottom:12px" role="status">Signing secret, shown only now. Copy it into your receiver:<br><span class="mono" style="overflow-wrap:anywhere">{{ $newSecret }}</span></div>
            @endif
            @forelse ($sites as $s)
                <div class="item" style="margin-bottom:12px" wire:key="site-{{ $s->id }}">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><h3 style="font-weight:600">{{ $s->name }}</h3>@if ($s->is_default)<span class="pill pos">Main</span>@endif<span class="meta" style="margin-left:auto">{{ \App\Publishing\Publisher::NAMES[$s->kind] }}</span></div>
                    <p class="meta" style="overflow-wrap:anywhere">{{ $s->url }}</p>
                    <p class="meta">{{ number_format($s->online_count) }} {{ str('page')->plural($s->online_count) }} online · checked {{ $s->checked_at?->timezone($tz)->format('j M Y, H:i') }}</p>
                    @if ($s->last_error)<p class="error" role="alert" style="margin-top:4px">{{ $s->last_error }}</p>@endif
                    @if ($canManage)
                        <div class="item-foot" style="margin-top:12px">
                            <button type="button" class="text-action" wire:click="check({{ $s->id }})">Check</button>
                            @unless ($s->is_default)<button type="button" class="text-action" wire:click="makeDefault({{ $s->id }})">Make it the main one</button>@endunless
                            <button type="button" class="text-action neg" wire:click="remove({{ $s->id }})" wire:confirm="Disconnect {{ $s->name }}? Pages already there stay online, and can no longer be changed from here.">Disconnect</button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="empty">No website yet.</p>
            @endforelse
        </div>
    </div>

    @if ($canManage)
    <div class="settings-row">
        <div>
            <h2>Connect a website</h2>
            @if ($kind === 'wordpress')
                <ol class="desc" style="list-style:decimal;padding-left:18px;display:grid;gap:6px;margin-top:8px">
                    <li><a href="{{ route('sites.plugin') }}" style="text-decoration:underline;font-weight:500;color:var(--text)">Download the plugin</a>.</li>
                    <li>In WordPress open Plugins, Add New, Upload Plugin. Install and activate it.</li>
                    <li>Open Users, Profile. Under Application Passwords add one named "Page Studio" and copy it.</li>
                    <li>Fill in the form.</li>
                </ol>
            @elseif ($kind === 'webflow')
                <ol class="desc" style="list-style:decimal;padding-left:18px;display:grid;gap:6px;margin-top:8px">
                    <li>In Webflow make a CMS collection with a Rich text field. Its template page decides how your pages look.</li>
                    <li>For search, add plain text fields "Meta title" and "Meta description" and use them in the template's SEO settings.</li>
                    <li>In Site settings open Apps &amp; integrations and make an API token that can read and write sites, pages and the CMS.</li>
                    <li>If you like, add a multi-line plain text field "Schema", and in the template's custom code put it between <span class="mono">&lt;script type="application/ld+json"&gt;</span> and <span class="mono">&lt;/script&gt;</span>. We fill it with structured data.</li>
                </ol>
                <p class="desc">An address like /solar/leeds/ becomes /your-collection/solar-leeds.</p>
            @elseif ($kind === 'shopify')
                <ol class="desc" style="list-style:decimal;padding-left:18px;display:grid;gap:6px;margin-top:8px">
                    <li>In Shopify's Dev Dashboard make an app for your store with the scope <span class="mono">write_online_store_pages</span>, and install it. To let us fix other pages of the store too, add <span class="mono">write_content</span>, <span class="mono">write_products</span> and <span class="mono">write_files</span>.</li>
                    <li>Copy its client ID and secret from the app's settings.</li>
                </ol>
                <p class="desc">An address like /solar/leeds/ becomes /pages/solar-leeds.</p>
            @else
                <p class="desc">Each page is sent as JSON to your address. Check the header <span class="mono">X-Page-Studio-Signature</span>: it is <span class="mono">sha256=</span> and the HMAC-SHA256 of the timestamp header, a dot and the body, made with your secret.</p>
                <p class="desc">Events: <span class="mono">ping</span>, <span class="mono">page.published</span>, <span class="mono">page.offline</span>. Answer with status 200 and, if you like, <span class="mono">{"url": "…"}</span>.</p>
            @endif
        </div>
        <form class="settings-panel" wire:submit="connect">
            <div class="field"><label for="s-kind">Kind</label><select id="s-kind" class="input" wire:model.live="kind"><option value="wordpress">WordPress</option><option value="webflow">Webflow</option><option value="shopify">Shopify</option><option value="webhook">Webhook (any other system)</option></select></div>
            @if ($kind !== 'webflow')
                <div class="field"><label for="s-url">{{ $kind === 'shopify' ? 'Store address' : 'Address' }}</label><input id="s-url" class="input" wire:model="url" placeholder="{{ ['wordpress' => 'https://www.example.com', 'shopify' => 'your-store.myshopify.com', 'webhook' => 'https://example.com/page-studio'][$kind] ?? '' }}" autocomplete="off" @error('url') aria-invalid="true" @enderror>@error('url')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            @endif
            @if (in_array($kind, ['wordpress', 'shopify'], true))
                <div class="field"><label for="s-user">{{ $kind === 'shopify' ? 'Client ID' : 'WordPress user name' }}</label><input id="s-user" class="input" wire:model="username" autocomplete="off" @error('username') aria-invalid="true" @enderror>@error('username')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
            @if ($kind !== 'webhook')
                <div class="field"><label for="s-pass">{{ ['wordpress' => 'Application password', 'webflow' => 'API token', 'shopify' => 'Client secret'][$kind] ?? '' }}</label><input id="s-pass" type="password" class="input mono" wire:model="password" autocomplete="off" @error('password') aria-invalid="true" @enderror>@error('password')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @if ($kind === 'wordpress')<p class="hint">Not your normal password.</p>@elseif ($kind === 'shopify')<p class="hint">With an older app, paste its token that starts with shpat_ and leave the client ID empty.</p>@endif</div>
            @endif
            @if ($kind === 'webflow' && ($collections || $errors->has('collection')))
                <div class="field"><label for="s-coll">Collection</label>
                    <select id="s-coll" class="input" wire:model="collection" @error('collection') aria-invalid="true" @enderror><option value="">Choose</option>@foreach ($collections as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                    @error('collection')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                @error('url')<p class="error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
            @endif
            <div class="actions"><button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="connect"><span wire:loading.remove wire:target="connect">Check and connect</span><span wire:loading wire:target="connect">Checking…</span></button></div>
        </form>
    </div>
    @endif

    @if ($canPublish && $sites->isNotEmpty())
    <div class="settings-row">
        <div><h2>A few pages a day</h2><p class="desc">Approved pages can go online by themselves, some each morning, instead of hundreds at once. You can then see how Google takes the first ones before the rest follow. Nothing goes online that was not approved.</p></div>
        <form class="settings-panel" wire:submit="savePerDay">
            <div class="field"><label for="s-day">Pages a day</label><input id="s-day" class="input" type="number" min="0" max="200" style="max-width:140px" wire:model="perDay" aria-describedby="s-day-h" @error('perDay') aria-invalid="true" @enderror>@error('perDay')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="s-day-h">0 means only when you press Publish.</p></div>
            <div class="actions"><button class="btn primary" type="submit">Save</button></div>
        </form>
    </div>
    @endif

    @if ($canPublish)
    <div class="settings-row">
        <div><h2>Download as HTML</h2><p class="desc">All approved and live pages as plain files, for any web server.</p></div>
        <div class="settings-panel">
            @if ($exportable)<a class="btn" href="{{ route('pages.export') }}">Download {{ number_format($exportable) }} {{ str('page')->plural($exportable) }}</a>@else<p class="hint">No approved pages yet.</p>@endif
        </div>
    </div>
    @endif
</div>
