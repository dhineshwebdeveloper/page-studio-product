<div @if ($page->status->isBusy()) wire:poll.4s @endif>
    @php
        $tz = app(\App\Support\CurrentWorkspace::class)->require()->timezone;
        $S = \App\Enums\PageStatus::class;
        $status = $page->status;
        $must = count($page->mustFix());
        $row = $page->values + ['company' => app(\App\Support\CurrentWorkspace::class)->require()->name];
        $heading = fn ($s) => \App\PageTypes\PageTypeSchema::fill($s['heading'], $row);
        $changeable = $canEdit && ! $status->isBusy();
        $online = $page->isOnline();
    @endphp
    <div class="title-row">
        <div style="min-width:0">
            <p class="meta" style="margin-bottom:4px"><a href="{{ route('pages') }}" class="text-action" style="font-weight:400;color:var(--muted)">Pages</a> /</p>
            <h1>{{ $page->title }}</h1>
            <p class="sub"><span class="pill {{ $status->tone() }}" style="vertical-align:1px">{{ $status->label() }}</span> <span class="mono" style="margin-left:6px;font-size:13px;overflow-wrap:anywhere">{{ $page->url_path }}</span></p>
        </div>
        @if (! $editing)
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($next && $canEdit)<a class="btn {{ $status === $S::ToCheck ? 'ghost' : '' }}" href="{{ route('pages.show', $next) }}" title="{{ $next->title }}">Next to check ({{ $waiting }})</a>@endif
            @if ($canEdit && $status === $S::Queued)<button type="button" class="btn" wire:click="stop">Take out of the queue</button>@endif
            @if ($changeable && $page->content)<button type="button" class="btn" wire:click="edit">Correct the text</button>@endif
            @if ($changeable && ! $page->content)<button type="button" class="btn primary" wire:click="write" @disabled($blocked || $page->problems)>Write this page</button>@endif
            @if ($canEdit && $page->content && in_array($status, [$S::Approved, $S::Rejected, $S::Failed]))<button type="button" class="btn" wire:click="reopen">Back to check</button>@endif
            @if ($canPublish && $status === $S::Approved)<button type="button" class="btn primary" wire:click="publish" @disabled($noSite)>{{ $online ? 'Publish the new text' : 'Publish' }}</button>@endif
            @if ($canPublish && $status === $S::ToCheck)
                <button type="button" class="btn primary" wire:click="approve" @if ($must) wire:confirm="{{ $must }} {{ $must === 1 ? 'rule is' : 'rules are' }} still broken on this page. Approve it anyway?" @endif>Approve</button>
            @endif
        </div>
        @endif
    </div>

    @if ($status === $S::Publishing)<p class="notice" role="status" style="margin-bottom:16px">On its way to {{ $page->site?->name ?? 'your website' }}.{{ $page->publish_error ? ' Last try: '.$page->publish_error : '' }}</p>
    @elseif ($status->isBusy())<p class="notice" role="status" style="margin-bottom:16px">{{ $status === $S::Writing ? 'The AI is writing and checking this page.' : 'In the queue. Pages are written one after another.' }}{{ $page->error ? ' Last try: '.$page->error : '' }}</p>@endif
    @if ($status === $S::Failed && $page->error)<p class="notice" role="alert" style="margin-bottom:16px">Not written: {{ $page->error }}</p>@endif
    @if ($page->problems)<p class="notice" style="margin-bottom:16px">{{ implode(' ', $page->problems) }} The AI can write this page when the data is complete.</p>@endif
    @if ($page->data_changed && $page->content)<p class="notice" style="margin-bottom:16px">The data changed after this text was written. Write it again, or correct the text.</p>@endif
    @if ($status === $S::Rejected)<p class="notice" style="margin-bottom:16px">Rejected by {{ $page->reviewer?->name ?? 'someone' }}: {{ $page->reject_reason }}</p>@endif
    @if ($status === $S::Approved)<p class="notice ok" style="margin-bottom:16px">Approved by {{ $page->reviewer?->name ?? 'someone' }} on {{ $page->reviewed_at?->timezone($tz)->format('j M Y, H:i') }}.{{ $noSite ? ' '.$noSite : '' }}@if ($noSite) <a href="{{ route(\App\Billing\Billing::blocked() ? 'billing' : 'sites') }}" style="text-decoration:underline">{{ \App\Billing\Billing::blocked() ? 'Billing' : 'Websites' }}</a>@endif</p>@endif
    @if ($page->publish_error && $status === $S::Approved)<p class="notice" role="alert" style="margin-bottom:16px">Not published: {{ $page->publish_error }}</p>@endif
    @if ($online)
        <p class="notice ok" style="margin-bottom:16px">{{ $page->live_revision === $page->revision ? 'Online' : 'Version '.$page->live_revision.' is still online' }}{{ $page->site ? ' on '.$page->site->name : '' }} since {{ $page->published_at?->timezone($tz)->format('j M Y, H:i') }}.
            @if ($page->live_url)<a href="{{ $page->live_url }}" target="_blank" rel="noopener" style="text-decoration:underline;font-weight:500">Open it</a>@endif
            @if ($canPublish && ! $status->isBusy())<button type="button" class="text-action" style="margin-left:8px;text-decoration:underline" wire:click="takeOffline" wire:confirm="{{ $page->site ? 'Take this page offline? Visitors will no longer find it.' : 'The website was disconnected, so the page stays there. Mark it as offline here?' }}">Take offline</button>@endif</p>
    @endif

    <div class="builder">
        <div style="min-width:0">
        @if ($editing)
            <form class="settings-panel" wire:submit="saveEdit">
                @error('form')<p class="notice" role="alert" style="margin-bottom:16px">{{ $message }}</p>@enderror
                <div class="field"><label for="e-mt">Meta title</label><input id="e-mt" class="input" wire:model="form.meta_title"><p class="hint">At most {{ $type['seo']['title_max'] }} characters.</p></div>
                <div class="field"><label for="e-md">Meta description</label><textarea id="e-md" class="input" rows="2" wire:model="form.meta_description"></textarea><p class="hint">At most {{ $type['seo']['description_max'] }} characters.</p></div>
                @foreach ($type['sections'] as $s)
                    <div class="field" wire:key="e-{{ $s['key'] }}">
                        @if ($s['kind'] === 'faq')
                            <span class="label">{{ $heading($s) }}</span>
                            @foreach ($form['sections'][$s['key']] ?? [] as $i => $qa)
                                <div class="item" wire:key="e-{{ $s['key'] }}-{{ $i }}">
                                    <div class="field"><label class="sr-only" for="e-{{ $s['key'] }}-{{ $i }}-q">Question {{ $i + 1 }}</label><input id="e-{{ $s['key'] }}-{{ $i }}-q" class="input" placeholder="Question" wire:model="form.sections.{{ $s['key'] }}.{{ $i }}.q"></div>
                                    <div class="field" style="margin-top:8px"><label class="sr-only" for="e-{{ $s['key'] }}-{{ $i }}-a">Answer {{ $i + 1 }}</label><textarea id="e-{{ $s['key'] }}-{{ $i }}-a" class="input" rows="3" placeholder="Answer" wire:model="form.sections.{{ $s['key'] }}.{{ $i }}.a"></textarea></div>
                                    <button type="button" class="text-action neg" style="margin-top:8px" wire:click="removeQuestion('{{ $s['key'] }}', {{ $i }})">Remove</button>
                                </div>
                            @endforeach
                            <div><button type="button" class="btn" wire:click="addQuestion('{{ $s['key'] }}')">Add a question</button></div>
                        @else
                            <label for="e-{{ $s['key'] }}">{{ $heading($s) }}</label>
                            <textarea id="e-{{ $s['key'] }}" class="input" rows="{{ $s['kind'] === 'list' ? 6 : 9 }}" wire:model="form.sections.{{ $s['key'] }}"></textarea>
                            <p class="hint">{{ $s['kind'] === 'list' ? 'One point per line.' : 'Leave an empty line between paragraphs.' }}</p>
                        @endif
                    </div>
                @endforeach
                <div class="actions"><button type="button" class="btn" wire:click="$set('editing', false)">Cancel</button><button type="submit" class="btn primary" wire:loading.attr="disabled">Save and check</button></div>
            </form>
        @elseif ($page->content)
            <div class="snippet" style="margin-bottom:24px">
                <p class="mono snippet-url">{{ $page->url_path }}</p>
                <p class="snippet-title">{{ $page->content['meta_title'] }}</p>
                <p>{{ $page->content['meta_description'] }}</p>
            </div>
            <article class="article">
                <h2 class="article-h1">{{ $page->title }}</h2>
                @foreach ($type['sections'] as $s)
                    @php $v = $page->content['sections'][$s['key']] ?? null; @endphp
                    @continue(! $v)
                    <h3>{{ $heading($s) }}</h3>
                    @if ($s['kind'] === 'faq' && is_array($v))
                        <dl>@foreach ($v as $qa)<dt>{{ $qa['q'] ?? '' }}</dt><dd>{{ $qa['a'] ?? '' }}</dd>@endforeach</dl>
                    @elseif (is_array($v))
                        <ul>@foreach ($v as $li)<li>{{ is_array($li) ? ($li['q'] ?? '') : $li }}</li>@endforeach</ul>
                    @else
                        @foreach (explode("\n\n", $v) as $para)<p>{{ $para }}</p>@endforeach
                    @endif
                @endforeach
            </article>
        @else
            <p class="empty">{{ $status->isBusy() ? 'The text appears here when it is ready.' : 'No text yet.' }}</p>
            @if ($blocked && $canEdit)<p class="hint" style="margin-top:8px">{{ $blocked }} <a href="{{ route(\App\Writing\WriteQueue::fix()[0]) }}" style="text-decoration:underline">{{ \App\Writing\WriteQueue::fix()[1] }}</a></p>@endif
        @endif

        <section aria-labelledby="com-h" style="margin-top:32px;max-width:70ch">
            <h2 id="com-h" style="font-size:16px;font-weight:600">Comments</h2>
            @foreach ($comments as $c)
                <div class="comment" wire:key="c-{{ $c->id }}"><span class="meta"><b style="color:var(--text);font-weight:500">{{ $c->user?->name ?? 'Former member' }}</b> · {{ $c->created_at->timezone($tz)->format('j M Y, H:i') }}</span><p>{{ $c->body }}</p></div>
            @endforeach
            @if ($canEdit)
                <form wire:submit="addComment" style="margin-top:8px">
                    <label class="sr-only" for="c-new">New comment</label>
                    <textarea id="c-new" class="input" rows="2" wire:model="comment" placeholder="Write to your team about this page"></textarea>
                    @error('comment')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn" style="margin-top:8px">Add comment</button>
                </form>
            @elseif ($comments->isEmpty())
                <p class="hint" style="margin-top:4px">No comments.</p>
            @endif
        </section>
        </div>

        <aside class="rail" aria-label="Page details">
            @if ($page->content)
            <section class="panel" aria-labelledby="chk-h">
                <header><h2 id="chk-h">Checks</h2><span class="meta num">{{ number_format($page->words) }} words · {{ $page->similarity }}% like closest page</span></header>
                <div class="rows">
                    @forelse (collect($page->issues)->sortBy(fn ($i) => $i['level'] !== 'must') as $i)
                        <div class="row" style="align-items:flex-start;min-height:0"><span class="pill {{ $i['level'] === 'must' ? 'neg' : 'warn' }}">{{ $i['level'] === 'must' ? 'Must fix' : 'Note' }}</span><span class="grow" style="overflow-wrap:anywhere">{{ $i['message'] }}</span></div>
                    @empty
                        <p class="notice ok">All rules passed.</p>
                    @endforelse
                </div>
            </section>
            @if ($changeable && ! $editing)
                <section class="panel" aria-labelledby="ask-h">
                    <header><h2 id="ask-h">Send back to the AI</h2></header>
                    <form wire:submit="write">
                        <div class="field"><label for="ask">What to change</label><textarea id="ask" class="input" rows="3" wire:model="note" aria-describedby="ask-h2"></textarea>@error('note')<p class="error">{{ $message }}</p>@enderror<p class="hint" id="ask-h2">Leave empty to have the whole page written again. The current text stays in the history.</p></div>
                        <div class="actions"><button type="submit" class="btn" @disabled($blocked || $page->problems)>Send to the AI</button></div>
                    </form>
                </section>
                @if (in_array($status, [$S::ToCheck, $S::Approved]))
                <section class="panel" aria-labelledby="rej-h">
                    <header><h2 id="rej-h">Reject</h2></header>
                    <form wire:submit="reject">
                        <div class="field"><label for="rej">Reason</label><textarea id="rej" class="input" rows="2" wire:model="reason" @error('reason') aria-invalid="true" @enderror></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                        <div class="actions"><button type="submit" class="btn danger">Reject this page</button></div>
                    </form>
                </section>
                @endif
            @endif
            @endif
            <section class="panel" aria-labelledby="dat-h">
                <header><h2 id="dat-h">Data</h2>@if ($canEdit && ! $status->isBusy())<a class="card-link" href="{{ route('pages.data', $page) }}">Change</a>@endif</header>
                <dl class="data-list">
                    @foreach ($type['fields'] as $f)
                        @php $v = $page->values[$f['key']] ?? ''; @endphp
                        @continue($v === '' || $v === [])
                        <div><dt>{{ $f['label'] }}</dt><dd>{{ is_array($v) ? implode("\n", $v) : $v }}</dd></div>
                    @endforeach
                </dl>
                <p class="meta" style="margin-top:12px">{{ $page->pageType->name }}{{ $page->dataSource ? ' · '.$page->dataSource->name : '' }}</p>
            </section>
            @if ($versions->isNotEmpty())
            <section class="panel" aria-labelledby="his-h">
                <header><h2 id="his-h">History</h2></header>
                <div class="rows">
                    @foreach ($versions as $v)
                        <div class="row" style="min-height:0" wire:key="v-{{ $v->id }}">
                            <div class="grow"><span>Version {{ $v->revision }}, {{ match ($v->source) { 'ai' => 'written by the AI', 'restore' => 'put back by '.($v->user?->name ?? 'someone'), default => 'corrected by '.($v->user?->name ?? 'someone') } }}</span><span class="sub">{{ $v->created_at->timezone($tz)->format('j M Y, H:i') }}</span></div>
                            @if ($v->revision === $page->revision)<span class="meta">Now</span>
                            @elseif ($changeable && ! $editing)<button type="button" class="text-action" wire:click="restore({{ $v->revision }})" wire:confirm="Put version {{ $v->revision }} back? The current text stays in the history.">Put back</button>@endif
                        </div>
                    @endforeach
                </div>
                @if ($page->ai_model)<p class="meta" style="margin-top:12px">{{ $page->ai_model }} · {{ number_format($page->tokens_in + $page->tokens_out) }} tokens used</p>@endif
            </section>
            @endif
            @if ($changeable && ! $online && ($page->content ? $canPublish : true))
                <p style="margin-top:16px"><button type="button" class="text-action neg" wire:click="delete" wire:confirm="Delete {{ $page->title }} with its data, text and comments? This cannot be undone.">Delete this page</button></p>
            @endif
        </aside>
    </div>
</div>
