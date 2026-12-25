<div>
    <div class="title-row"><div><h1>SEO settings</h1><p class="sub">What is checked, who you are, and the tools that help.</p></div></div>
    <x-seo.nav on="seo.tools"/>

    <form class="settings-row" style="padding-top:0" wire:submit="saveWebsite">
        <div><h2>Your website</h2><p class="desc">The check reads up to {{ number_format(config('studio.seo_pages')) }} pages, starting with your sitemap and the pages made here.</p>
            <p class="desc">On a connected website we can fix titles, descriptions, links and image texts: in WordPress on any page or post, in Shopify on products, collections, pages and blog posts, in Webflow on CMS items. On fixed Webflow pages only the title and description can be changed. Whole texts can be rewritten on pages made here.</p></div>
        <div class="settings-panel">
            <div class="field"><label for="t-url">Address</label><input id="t-url" class="input" wire:model="url" placeholder="https://www.example.com" @disabled(! $canManage) @error('url') aria-invalid="true" @enderror>@error('url')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            <div class="field"><label class="check" style="font-weight:400"><input type="checkbox" wire:model="weekly" @disabled(! $canManage)> <span>Every Monday: check the website, let the AI write up to 25 fixes, and email the owner to approve them</span></label></div>
            <div class="field"><label class="check" style="font-weight:400"><input type="checkbox" wire:model.live="related" @disabled(! $canManage)> <span>Link the pages made here to each other. Each page ends with up to five links to the nearest ones; older pages are sent again each night when new ones are online</span></label></div>
            @if ($related)<div class="field"><label for="t-rel">Heading above these links</label><input id="t-rel" class="input" maxlength="80" wire:model="relatedTitle" @disabled(! $canManage) @error('relatedTitle') aria-invalid="true" @enderror>@error('relatedTitle')<p class="error" role="alert">{{ $message }}</p>@enderror</div>@endif
            <div class="field"><label for="t-rivals">Competitors <span class="meta" style="font-weight:400">optional</span></label><input id="t-rivals" class="input" wire:model="competitors" placeholder="example.com, example.org" aria-describedby="t-rivals-h" @disabled(! $canManage) @error('competitors') aria-invalid="true" @enderror>@error('competitors')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="t-rivals-h">Up to three. Needs Semrush or Ahrefs; each one costs about as many units as reading your own searches.</p></div>
            @if ($canManage)<div class="actions"><button type="submit" class="btn primary">Save</button></div>@endif
        </div>
    </form>

    <form class="settings-row" wire:submit="saveReaders">
        <div><h2>Monthly report by email</h2><p class="desc">On the first of each month: the health of your website, what was solved, what comes next and what Google shows.</p>
            <p class="desc">Readers need no account. Each email has a link to stop it.</p></div>
        <div class="settings-panel">
            @if (\App\Support\Mailing::isOff())<p class="notice" style="margin-bottom:12px">Email is not set up on this server yet, so no report goes out. The report is under SEO, Report at any time.</p>@endif
            <div class="field"><label for="t-readers">Send it to</label><input id="t-readers" class="input" wire:model="readers" placeholder="owner@example.com, client@example.com" aria-describedby="t-readers-h" @disabled(! $canManage) @error('readers') aria-invalid="true" @enderror>@error('readers')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="t-readers-h">Up to five addresses. Empty: no report is sent.</p></div>
            @if ($canManage)<div class="actions"><button type="button" class="btn" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest">Send me one now</button><button type="submit" class="btn primary">Save</button></div>@endif
        </div>
    </form>

    <form class="settings-row" wire:submit="saveCompany">
        <div><h2>Your company</h2><p class="desc">Told to Google and AI assistants in their own format (schema.org), on your WordPress home page after you approve it, and on the pages made here from their next publishing on.</p>
            <p class="desc">Write everything exactly as in your Google Business Profile. Different spellings make search engines unsure.</p></div>
        <div class="settings-panel">
            <div class="field"><label for="c-type">Kind</label><select id="c-type" class="input" wire:model="company.type" @disabled(! $canManage)>@foreach (\App\Seo\Company::TYPES as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
            @foreach (['name' => 'Name', 'phone' => 'Phone', 'street' => 'Street and number', 'postcode' => 'Postcode', 'city' => 'City', 'country' => 'Country, two letters'] as $k => $l)
                <div class="field"><label for="c-{{ $k }}">{{ $l }}</label><input id="c-{{ $k }}" class="input" wire:model="company.{{ $k }}" @if ($k === 'country') placeholder="GB" @endif @disabled(! $canManage) @error("company.$k") aria-invalid="true" @enderror>@error("company.$k")<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            @endforeach
            <div class="field"><label for="c-profiles">Your profiles elsewhere</label><textarea id="c-profiles" class="input" rows="3" wire:model="company.profiles" aria-describedby="c-profiles-h" @disabled(! $canManage) @error('company.profiles') aria-invalid="true" @enderror></textarea>@error('company.profiles')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="c-profiles-h">Facebook, LinkedIn, Google Maps and so on, one address per line.</p></div>
            @if ($canManage)<div class="actions"><button type="submit" class="btn primary">Save</button></div>@endif
        </div>
    </form>

    <div class="settings-row">
        <div><h2>Your SEO tools</h2><p class="desc">They run on your own account there. One check reads up to 100 searches: about 1,050 API units at Semrush, 2,400 at Ahrefs.</p></div>
        <div class="settings-panel">
            @forelse ($connections as $c)
                <div class="item" style="margin-bottom:12px" wire:key="t-{{ $c->id }}">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><h3 style="font-weight:600">{{ \App\Seo\SeoTool::NAMES[$c->tool] }}</h3>
                        <span class="meta" style="margin-left:auto">{{ \App\Livewire\Seo\Tools::COUNTRIES[$c->country] ?? $c->country }}{{ $c->with_audit ? ', with site audit' : '' }}</span></div>
                    @if ($c->last_error)<p class="hint" style="color:var(--negative)">{{ $c->last_error }}</p>@elseif ($c->synced_at)<p class="meta">Last read {{ $c->synced_at->diffForHumans() }}</p>@endif
                    @if ($canManage)<div class="item-foot"><button type="button" class="text-action neg" wire:click="remove('{{ $c->tool }}')" wire:confirm="Remove {{ \App\Seo\SeoTool::NAMES[$c->tool] }} and its key?">Remove</button></div>@endif
                </div>
            @empty
                <p class="empty">No tool yet. The website check works without one.</p>
            @endforelse
        </div>
    </div>

    @if ($canManage)
        <form class="settings-row" wire:submit="connect">
            <div><h2>Connect a tool</h2><p class="desc">The key is tried before it is saved, and stored encrypted. To replace a key, connect the same tool again.</p></div>
            <div class="settings-panel">
                <div class="field"><label for="t-tool">Tool</label><select id="t-tool" class="input" wire:model.live="tool">@foreach (\App\Seo\SeoTool::NAMES as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
                <div class="field"><label for="t-key">API key</label><input id="t-key" type="password" class="input mono" autocomplete="off" wire:model="key" aria-describedby="t-key-h" @error('key') aria-invalid="true" @enderror>@error('key')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <p class="hint" id="t-key-h">{{ $tool === 'semrush' ? 'A version 4 key, from Subscription info, API units. Reading rights are enough.' : 'From Account settings, API keys. Your Ahrefs plan must include API access.' }}</p></div>
                <div class="field"><label for="t-country">Google in</label><select id="t-country" class="input" wire:model="country">@foreach (\App\Livewire\Seo\Tools::COUNTRIES as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
                <div class="field"><label class="check" style="font-weight:400"><input type="checkbox" wire:model="withAudit"> <span>Also read the tool's own site audit. {{ $tool === 'semrush' ? 'Semrush charges 100 units for each kind of problem.' : 'Ahrefs charges up to 550 units.' }}</span></label></div>
                <div class="actions"><button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="connect"><span wire:loading.remove wire:target="connect">Check and save</span><span wire:loading wire:target="connect">Checking…</span></button></div>
            </div>
        </form>
    @endif
</div>
