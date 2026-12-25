<div>
    @php $me = auth()->id(); $myRole = app(\App\Support\CurrentWorkspace::class)->role(); @endphp
    <div class="title-row">
        <div>
            <h1>Team</h1>
            <p class="sub">{{ $members->count() }} {{ str('member')->plural($members->count()) }}{{ $invites->count() ? ', '.$invites->count().' '.str('invite')->plural($invites->count()).' waiting' : '' }}.</p>
        </div>
    </div>

    @if ($canManage)
    <section class="panel" style="margin-bottom:var(--gap)" aria-labelledby="inv-h">
        <header><h2 id="inv-h">Invite someone</h2><span class="meta">The invite link works for 7 days.</span></header>
        <form wire:submit="invite" style="display:grid;grid-template-columns:minmax(0,1fr) 180px auto;gap:12px;align-items:start" class="invite-form">
            <div class="field">
                <label for="inv-email" class="sr-only">Email</label>
                <input id="inv-email" type="email" class="input" wire:model="email" placeholder="name@company.com" autocomplete="off" @error('email') aria-invalid="true" aria-describedby="inv-email-e" @enderror>
                @error('email')<p class="error" id="inv-email-e">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="inv-role" class="sr-only">Role</label>
                <select id="inv-role" class="input" wire:model="role">
                    @foreach ($roles as $r)<option value="{{ $r->value }}">{{ $r->label() }}</option>@endforeach
                </select>
            </div>
            <button class="btn primary" type="submit" style="height:40px" wire:loading.attr="disabled" wire:target="invite">Send invite</button>
        </form>
        @if ($link)
            <div class="notice ok" style="margin-top:12px;display:flex;gap:12px;align-items:center;flex-wrap:wrap" role="status" x-data="{ done: false }">
                <span style="flex:1 1 300px;min-width:0">{{ \App\Support\Mailing::isOff() ? 'Email is not set up on this server, so nothing was sent. Give them this link:' : 'The email is on its way. You can also send this link yourself; it works only for that email address:' }}<br><span class="mono" style="overflow-wrap:anywhere;font-size:13px">{{ $link }}</span></span>
                <button type="button" class="btn" @click="navigator.clipboard?.writeText(@js($link)).then(() => { done = true; setTimeout(() => done = false, 2000) })"><span x-text="done ? 'Copied' : 'Copy link'">Copy link</span></button>
            </div>
        @endif
        <dl style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 24px;margin-top:16px" class="roles-help">
            @foreach ($roles as $r)
                <div><dt style="font-weight:500">{{ $r->label() }}</dt><dd class="hint" style="margin:2px 0 0">{{ $r->description() }}</dd></div>
            @endforeach
        </dl>
    </section>
    @endif

    <section class="panel" aria-labelledby="mem-h" style="margin-bottom:var(--gap)">
        <header><h2 id="mem-h">Members</h2></header>
        <div class="table-wrap">
            <table class="data stack">
                <thead><tr><th>Name</th><th>Role</th><th class="hide-sm">Joined</th><th class="n"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($members as $m)
                    @php $isOwner = $m->pivot->role === 'owner'; @endphp
                    <tr wire:key="m-{{ $m->id }}">
                        <td>
                            <div style="display:flex;align-items:center;gap:12px;min-width:0">
                                <x-person :user="$m"/>
                                <div style="min-width:0"><span style="display:block;font-weight:500">{{ $m->name }}@if($m->id === $me) <span class="meta">(you)</span>@endif</span><span class="sub truncate">{{ $m->email }}</span></div>
                            </div>
                        </td>
                        <td>
                            @if ($canManage && ! $isOwner && $m->id !== $me)
                                <label class="sr-only" for="role-{{ $m->id }}">Role of {{ $m->name }}</label>
                                <select id="role-{{ $m->id }}" class="input" style="height:32px;width:auto" wire:change="changeRole({{ $m->id }}, $event.target.value)">
                                    @foreach ($roles as $r)<option value="{{ $r->value }}" @selected($m->pivot->role === $r->value)>{{ $r->label() }}</option>@endforeach
                                </select>
                            @else
                                {{ ucfirst($m->pivot->role) }}
                            @endif
                        </td>
                        <td class="hide-sm num" style="color:var(--muted)">{{ $m->pivot->created_at?->format('j M Y') ?? '—' }}</td>
                        <td class="n">
                            @if ($canManage && ! $isOwner && $m->id !== $me)
                                <button type="button" class="text-action neg" wire:click="removeMember({{ $m->id }})" wire:confirm="Remove {{ $m->name }} from this workspace?">Remove</button>
                                @if ($myRole === \App\Enums\Role::Owner)<button type="button" class="text-action" wire:click="makeOwner({{ $m->id }})" wire:confirm="Make {{ $m->name }} the owner? You stay in the team as an admin, and only they can change this back.">Make owner</button>@endif
                            @elseif ($m->id === $me && ! $isOwner)
                                <button type="button" class="text-action neg" wire:click="leave" wire:confirm="Leave this workspace? You will need a new invite to come back.">Leave</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" aria-labelledby="pend-h">
        <header><h2 id="pend-h">Invites waiting</h2></header>
        @if ($invites->isEmpty())
            <p class="empty">No invites waiting.</p>
        @else
        <div class="table-wrap">
            <table class="data stack">
                <thead><tr><th>Email</th><th>Role</th><th class="hide-sm">Invited by</th><th class="hide-sm">Works until</th><th class="n"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($invites as $inv)
                    <tr wire:key="i-{{ $inv->id }}">
                        <td><span class="truncate" style="display:block">{{ $inv->email }}</span>@if($inv->isExpired())<span class="sub" style="color:var(--negative)">Expired</span>@endif</td>
                        <td>{{ $inv->role->label() }}</td>
                        <td class="hide-sm" style="color:var(--muted)">{{ $inv->inviter?->name ?? '—' }}</td>
                        <td class="hide-sm num" style="color:var(--muted)">{{ $inv->expires_at->format('j M Y') }}</td>
                        <td class="n" style="white-space:nowrap">
                            @if ($canManage)
                                <button type="button" class="text-action" wire:click="resendInvite({{ $inv->id }})">Send again</button>
                                <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                <button type="button" class="text-action neg" wire:click="revokeInvite({{ $inv->id }})" wire:confirm="Cancel the invite for {{ $inv->email }}?">Cancel</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
</div>
