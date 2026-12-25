<div>
    <div class="title-row">
        <div>
            <p class="meta" style="margin-bottom:4px"><a href="{{ $pageId ? route('pages.show', $pageId) : route('pages') }}" class="text-action" style="font-weight:400;color:var(--muted)">{{ $pageId ? 'Back to the page' : 'Pages' }}</a> /</p>
            <h1>{{ $pageId ? 'Page data' : 'Add a page' }}</h1>
            <p class="sub">The AI writes only from what is here. Leave out anything you cannot stand behind.</p>
        </div>
    </div>
    @if ($idea)
        <section class="panel" style="max-width:760px;margin-bottom:var(--gap);padding:16px 20px" aria-labelledby="brief-h">
            <h2 id="brief-h">From the content plan: {{ $idea->title }}</h2>
            <p class="meta" style="margin-top:6px">Searches: {{ collect($idea->brief['searches'])->pluck('term')->implode(', ') }}</p>
            @if ($idea->brief['facts'])<p style="margin-top:10px">Only you know this. Write it under your facts:</p><ul class="reasons">@foreach ($idea->brief['facts'] as $v)<li>{{ $v }}</li>@endforeach</ul>@endif
            @unless ($hasGuide)
                <p style="margin-top:10px">{{ $canManage ? 'The page type "Article or guide" has a field for each part of this brief. Or choose one of your own page types below.' : 'Choose a page type below. An admin can add "Article or guide", which has a field for each part of this brief.' }}</p>
                @if ($canManage)<div style="margin-top:12px"><button type="button" class="btn primary" wire:click="useGuide" wire:loading.attr="disabled">Set up "Article or guide" and fill it in</button></div>@endif
            @endunless
        </section>
    @endif
    @if (! $this->type)
        <p class="empty">Set up a page type first: it says which data each page needs.</p>
    @else
    <form class="settings-panel" style="max-width:760px" wire:submit="save">
        @error('form')<p class="notice" role="alert" style="margin-bottom:16px">{{ $message }}</p>@enderror
        @unless ($pageId)
            <div class="field">
                <label for="r-type">Page type</label>
                <select id="r-type" class="input" wire:model.live="typeId">
                    @foreach ($types as $t)<option value="{{ $t->public_id }}">{{ $t->name }}{{ $t->isActive() ? '' : ' (draft)' }}</option>@endforeach
                </select>
            </div>
        @endunless
        @foreach ($this->type->fields as $f)
            @php $id = 'v-'.$f['key']; $long = in_array($f['type'], ['list', 'long_text']); @endphp
            <div class="field" wire:key="{{ $typeId }}-{{ $f['key'] }}">
                <label for="{{ $id }}">{{ $f['label'] }}@unless ($f['required']) <span class="meta" style="font-weight:400">optional</span>@endunless</label>
                @if ($long)
                    <textarea id="{{ $id }}" class="input" rows="4" wire:model="values.{{ $f['key'] }}" aria-describedby="{{ $id }}-h"></textarea>
                @else
                    <input id="{{ $id }}" class="input" wire:model="values.{{ $f['key'] }}" aria-describedby="{{ $id }}-h">
                @endif
                <p class="hint" id="{{ $id }}-h">{{ trim(($f['hint'] ?? '').($f['type'] === 'list' && ! str_contains($f['hint'] ?? '', 'per line') ? ' One per line.' : '')) }}</p>
            </div>
        @endforeach
        <div class="actions">
            @unless ($pageId)<button type="button" class="btn" wire:click="save(true)" wire:loading.attr="disabled">Save and add another</button>@endunless
            <button type="submit" class="btn primary" wire:loading.attr="disabled">Save</button>
        </div>
    </form>
    @endif
</div>
