<div @if ($running) wire:poll.5s @endif>
    <div class="title-row"><div><h1>Links from other websites</h1><p class="sub">These websites link to a competitor, so they may also link to you. You ask them; we keep the list.</p></div>
        @if ($canEdit && $rivals)<div style="display:flex;gap:8px;flex-wrap:wrap">@foreach ($tools as $t)
            <button type="button" class="btn primary" wire:click="find('{{ $t }}')" @disabled($running) wire:confirm="{{ $t === 'semrush' ? 'Look now? This uses up to '.number_format((\App\Seo\LinkSearch::OWN + count($rivals) * \App\Seo\LinkSearch::THEIRS) * 40).' of your Semrush API units.' : 'Look now? Ahrefs charges your account for up to '.(\App\Seo\LinkSearch::OWN + count($rivals) * \App\Seo\LinkSearch::THEIRS).' rows.' }}">{{ $running ? 'Looking…' : 'Look with '.\App\Seo\SeoTool::NAMES[$t] }}</button>@endforeach</div>@endif</div>
    <x-seo.nav on="seo.links"/>
    @if ($tools->isEmpty() || ! $rivals)
        <p class="empty"><span>This needs Semrush or Ahrefs, and the names of your competitors. <a href="{{ route('seo.tools') }}" style="text-decoration:underline">Set them up</a></span></p>
    @endif
    @if ($error)<p class="notice" role="status" style="margin-bottom:16px">{{ $error }}</p>@endif
    @if ($counts->isNotEmpty())
        <div class="filters" role="group" aria-label="Show">
            @foreach (\App\Livewire\Seo\Links::TABS as $k => $l)<button type="button" class="btn {{ $tab === $k ? 'on' : '' }}" aria-pressed="{{ $tab === $k ? 'true' : 'false' }}" wire:click="show('{{ $k }}')">{{ $l }} <span class="count num">{{ $counts[$k] ?? 0 }}</span></button>@endforeach
        </div>
        <p class="hint" style="margin-bottom:12px">{{ ['open' => 'Look at how they link to the competitor, then write to them: a listing, a supplier page, a useful guide. Do not buy links; Google punishes that.', 'asked' => 'When one of them links to you, the next search moves it to "Links to us".', 'won' => 'These links are there.', 'dismissed' => 'We do not show these again.'][$tab] }}</p>
        @if ($rows->isEmpty())
            <p class="empty">Nothing here.</p>
        @else
            <div class="table-wrap"><table class="data"><thead><tr><th>Website</th><th class="n">Authority</th><th class="hide-sm">Links to</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="l-{{ $r->id }}"><td style="overflow-wrap:anywhere"><a href="https://{{ $r->domain }}" target="_blank" rel="noopener nofollow" style="font-weight:500">{{ $r->domain }}</a></td><td class="n num">{{ $r->authority }}</td><td class="hide-sm" style="overflow-wrap:anywhere">{{ implode(', ', $r->rivals) }}</td>
                    <td class="n" style="white-space:nowrap">@if ($canEdit)
                        @if ($r->status === 'open')<button type="button" class="text-action" wire:click="mark({{ $r->id }}, 'asked')">Asked</button> <button type="button" class="text-action" style="margin-left:12px" wire:click="mark({{ $r->id }}, 'dismissed')">Not for us</button>
                        @elseif ($r->status === 'asked')<button type="button" class="text-action" wire:click="mark({{ $r->id }}, 'won')">Links to us</button> <button type="button" class="text-action" style="margin-left:12px" wire:click="mark({{ $r->id }}, 'open')">Back</button>
                        @else<button type="button" class="text-action" wire:click="mark({{ $r->id }}, 'open')">Back</button>@endif
                    @endif</td></tr>@endforeach</tbody></table></div>
            <div style="margin-top:16px">{{ $rows->links() }}</div>
        @endif
    @elseif ($tools->isNotEmpty() && $rivals && ! $running)
        <p class="empty">Nothing yet. Press the button above.</p>
    @endif
</div>
