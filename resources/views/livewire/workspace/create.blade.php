<div style="padding:32px">
    <h1 style="font-size:var(--fs-title);line-height:28px;font-weight:600">New workspace</h1>
    <p style="margin:6px 0 24px;color:var(--muted)">{{ $hasWorkspaces ? 'A separate space with its own team, pages and keys. Agencies use one per client.' : 'You are not in any workspace yet. Create one for your company.' }}</p>
    <form wire:submit="create">
        <div class="field">
            <label for="nw-name">Name</label>
            <input id="nw-name" class="input" wire:model="name" autofocus @error('name') aria-invalid="true" @enderror>
            @error('name')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="nw-tz">Time zone</label>
            <select id="nw-tz" class="input" wire:model="timezone">
                @foreach ($timezones as $tz)<option value="{{ $tz }}">{{ $tz }}</option>@endforeach
            </select>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:24px">
            @if ($hasWorkspaces)<a class="btn ghost" href="{{ route('dashboard') }}">Cancel</a>@endif
            <button class="btn primary" type="submit">Create workspace</button>
        </div>
    </form>
</div>
