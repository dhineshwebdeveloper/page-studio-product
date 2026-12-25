<div>
    <div class="title-row"><div><h1>AI keys</h1><p class="sub">Pages are written on your own account, so you pay the AI company directly. Keys are stored encrypted and never shown again.</p></div></div>

    <div class="settings-row">
        <div><h2>Your AI services</h2><p class="desc">One of them writes your pages. Look up the price of a model before you write many pages with it.</p></div>
        <div class="settings-panel">
            @forelse ($connections as $c)
                <div class="item" style="margin-bottom:12px" wire:key="ai-{{ $c->id }}">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        <h3 style="font-weight:600">{{ $c->client()->name() }}</h3>
                        @if ($c->is_default)<span class="pill pos">Writes your pages</span>@endif
                        <span class="meta" style="margin-left:auto">{{ $c->keyEnding() }}</span>
                    </div>
                    @if ($c->base_url)<p class="meta mono" style="overflow-wrap:anywhere">{{ $c->base_url }}</p>@endif
                    <div class="field">
                        <label for="model-{{ $c->id }}">Model</label>
                        <select id="model-{{ $c->id }}" class="input" wire:change="setModel({{ $c->id }}, $event.target.value)" @disabled(! $canManage)>
                            @foreach ($c->models as $m)<option value="{{ $m }}" @selected($m === $c->model)>{{ $m }}</option>@endforeach
                        </select>
                    </div>
                    @if ($canManage)
                        <div class="item-foot">
                            @unless ($c->is_default)<button type="button" class="text-action" wire:click="makeDefault({{ $c->id }})">Write pages with this</button>@endunless
                            <button type="button" class="text-action neg" wire:click="remove({{ $c->id }})" wire:confirm="Remove {{ $c->client()->name() }} and its key?">Remove</button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="empty">No AI service yet. Add one below.</p>
            @endforelse
        </div>
    </div>

    @if ($canManage)
    <div class="settings-row">
        <div>
            <h2>Add a service</h2>
            <p class="desc">The key is tried before it is saved. To replace a key, add the same service again.</p>
            @if ($provider === 'custom')<p class="desc">Works with any service in OpenAI's format, for example LiteLLM, vLLM, LM Studio or Ollama.</p>@endif
        </div>
        <form class="settings-panel" wire:submit="save">
            <div class="field">
                <label for="ai-provider">Service</label>
                <select id="ai-provider" class="input" wire:model.live="provider">@foreach ($choices as $p => $name)<option value="{{ $p }}">{{ $name }}</option>@endforeach</select>
            </div>
            @if ($provider === 'custom')
                <div class="field"><label for="ai-label">Name</label><input id="ai-label" class="input" wire:model="label" placeholder="Our AI server" @error('label') aria-invalid="true" @enderror>@error('label')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="ai-base">API address</label><input id="ai-base" class="input mono" wire:model="baseUrl" placeholder="https://ai.example.com/v1" autocomplete="off" aria-describedby="ai-base-h" @error('baseUrl') aria-invalid="true" @enderror>@error('baseUrl')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="ai-base-h">Often ends in /v1. We add /chat/completions to it.</p></div>
                <div class="field"><label for="ai-model">Model <span class="meta" style="font-weight:400">optional</span></label><input id="ai-model" class="input mono" wire:model="model" autocomplete="off" aria-describedby="ai-model-h" @error('model') aria-invalid="true" @enderror>@error('model')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="hint" id="ai-model-h">Needed only when the service does not list its models.</p></div>
            @endif
            <div class="field">
                <label for="ai-key">Key @if ($provider === 'custom')<span class="meta" style="font-weight:400">if it needs one</span>@endif</label>
                <input id="ai-key" type="password" class="input mono" autocomplete="off" wire:model="key" @error('key') aria-invalid="true" @enderror>
                @error('key')<p class="error" role="alert">{{ $message }}</p>@enderror
                @if ($keyUrl)<p class="hint"><a href="{{ $keyUrl }}" target="_blank" rel="noopener" style="text-decoration:underline">Get a key from {{ $choices[$provider] }}</a></p>@endif
            </div>
            <div class="actions"><button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Check and save</span><span wire:loading wire:target="save">Checking…</span></button></div>
        </form>
    </div>
    @endif
</div>
