<div>
    @php $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone; @endphp
    <div class="title-row">
        <div>
            <h1>Page types</h1>
            <p class="sub">{{ $types->isEmpty() ? 'A page type is the recipe for one kind of page: its data, address, sections and rules.' : $types->where('status', 'active')->count().' active, '.$types->where('status', 'draft')->count().' '.str('draft')->plural($types->where('status', 'draft')->count()).'. Each page you write uses one of them.' }}</p>
        </div>
        @if ($canManage && ! $choosing)
            <button type="button" class="btn primary" wire:click="$set('choosing', true)"><x-icon name="plus" style="width:14px;height:14px"/>New page type</button>
        @endif
    </div>

    @if ($canManage && ($choosing || $types->isEmpty()))
        <section class="panel" style="margin-bottom:var(--gap)" aria-labelledby="start-h">
            <header>
                <h2 id="start-h">Start from</h2>
                @if ($types->isNotEmpty())<button type="button" class="text-action" wire:click="$set('choosing', false)">Cancel</button>@endif
            </header>
            <div class="rows">
                @foreach ($starters as $key => $s)
                    <div class="row" wire:key="st-{{ $key }}">
                        <div class="grow">
                            <span style="font-weight:500">{{ $s['name'] }}</span>
                            <span class="sub">{{ $s['summary'] }}</span>
                        </div>
                        @if ($key !== 'blank')<span class="mono hide-sm" style="color:var(--muted);font-size:13px">{{ $s['data']['url_pattern'] }}</span>@endif
                        <button type="button" class="btn" wire:click="create('{{ $key }}')" wire:loading.attr="disabled">Use</button>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($types->isEmpty())
        @unless ($canManage)
            <p class="empty">No page types yet. The owner or an admin sets them up.</p>
        @endunless
    @else
        <div class="table-wrap">
            <table class="data stack">
                <thead><tr><th>Name</th><th>Address</th><th class="n hide-sm">Fields</th><th class="n hide-sm">Sections</th><th>Status</th><th class="hide-sm">Last change</th><th class="n"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($types as $t)
                    <tr wire:key="pt-{{ $t->id }}">
                        <td>
                            <a href="{{ route('page-types.edit', $t) }}" style="font-weight:500">{{ $t->name }}</a>
                            @if ($t->description)<span class="sub truncate" style="max-width:24ch">{{ $t->description }}</span>@endif
                        </td>
                        <td class="mono" style="font-size:13px;color:var(--muted)">{{ $t->url_pattern }}</td>
                        <td class="n num hide-sm">{{ count($t->fields) }}</td>
                        <td class="n num hide-sm">{{ count($t->sections) }}</td>
                        <td>@if ($t->isActive())<span class="pill pos">Active</span>@else<span class="pill">Draft</span>@endif</td>
                        <td class="hide-sm date" style="color:var(--muted)">{{ $t->updated_at->timezone($tz)->format('j M Y') }}<span class="sub">Version {{ $t->version }}@if($t->editor), {{ $t->editor->name }}@endif</span></td>
                        <td class="n" style="white-space:nowrap">
                            <a class="text-action" href="{{ route('page-types.edit', $t) }}">{{ $canManage ? 'Edit' : 'View' }}</a>
                            @if ($canManage)
                                <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                <button type="button" class="text-action" wire:click="duplicate('{{ $t->public_id }}')">Copy</button>
                                <span style="color:var(--control);margin:0 6px" aria-hidden="true">·</span>
                                <button type="button" class="text-action neg" wire:click="archive('{{ $t->public_id }}')" wire:confirm="Archive {{ $t->name }}? Pages already written keep their text.">Archive</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
