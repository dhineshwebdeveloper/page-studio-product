<div>
    <div class="title-row"><div><h1>Workspace settings</h1><p class="sub">Created {{ $this->createdAt() }}.</p></div></div>

    <div class="settings-row">
        <div><h2>General</h2><p class="desc">The name shows to your team and in invite emails. Dates in this workspace use its time zone.</p></div>
        <form class="settings-panel" wire:submit="save">
            <div class="field">
                <label for="ws-name">Workspace name</label>
                <input id="ws-name" class="input" wire:model="name" @disabled(! $canManage) @error('name') aria-invalid="true" @enderror>
                @error('name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="ws-tz">Time zone</label>
                <select id="ws-tz" class="input" wire:model="timezone" @disabled(! $canManage)>
                    @foreach ($timezones as $tz)<option value="{{ $tz }}">{{ $tz }}</option>@endforeach
                </select>
                @error('timezone')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="actions">
                @if ($canManage)
                    <button class="btn primary" type="submit">Save</button>
                @else
                    <p class="hint">Only the owner and admins can change these.</p>
                @endif
            </div>
        </form>
    </div>

    @if ($canDelete)
    <div class="settings-row">
        <div><h2>Delete workspace</h2><p class="desc">Closes the workspace for everyone in it: team, settings and pages. Keys and website sign-ins are erased at once, the rest after {{ config('studio.keep_deleted_days') }} days. Pages on your website and your account stay.</p></div>
        <form class="settings-panel" wire:submit="deleteWorkspace">
            <div class="field">
                <label for="ws-del">Type <b>{{ $name }}</b> to confirm</label>
                <input id="ws-del" class="input" wire:model="confirmName" autocomplete="off" @error('confirmName') aria-invalid="true" @enderror>
                @error('confirmName')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="actions"><button class="btn danger" type="submit">Delete this workspace</button></div>
        </form>
    </div>
    @endif
</div>
