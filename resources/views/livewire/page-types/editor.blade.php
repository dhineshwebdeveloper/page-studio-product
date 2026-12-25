<div>
    @php
        $tabs = ['fields' => 'Data fields', 'sections' => 'Sections', 'address' => 'Basics and address', 'writing' => 'Writing brief', 'rules' => 'Rules'];
        $err = fn ($k) => $errors->first('form.'.$k);
        $p = $this->preview;
    @endphp

    <div class="title-row">
        <div style="min-width:0">
            <p class="meta" style="margin-bottom:4px"><a href="{{ route('page-types') }}" class="text-action" style="font-weight:400;color:var(--muted)">Page types</a> /</p>
            <h1 class="truncate">{{ $form['name'] ?: 'Untitled page type' }}</h1>
            <p class="sub">
                @if ($type->isActive())<span class="pill pos" style="vertical-align:1px">Active</span>@else<span class="pill" style="vertical-align:1px">Draft</span>@endif
                <span style="margin-left:6px">Version {{ $type->version }} · {{ count($form['fields']) }} {{ str('field')->plural(count($form['fields'])) }} · {{ count($form['sections']) }} {{ str('section')->plural(count($form['sections'])) }}</span>
            </p>
        </div>
        @if ($canManage)
            <div style="display:flex;align-items:center;gap:12px">
                <span class="meta" wire:loading.remove wire:target="save">{{ $this->dirty ? 'Unsaved changes' : 'All changes saved' }}</span>
                <span class="meta" wire:loading wire:target="save">Saving…</span>
                <button type="button" class="btn primary" wire:click="save" @disabled(! $this->dirty)>Save</button>
            </div>
        @else
            <span class="meta">Only the owner and admins can change page types.</span>
        @endif
    </div>

    <div class="tabs" role="tablist" aria-label="Page type parts">
        @foreach ($tabs as $key => $label)
            @php $tabErrors = collect($errors->getMessages())->keys()->filter(fn ($k) => str_starts_with($k, 'form.'.($key === 'address' ? '' : $key)) && ($key !== 'address' || preg_match('/^form\.(name|url_pattern|seo|status|description)/', $k)))->count(); @endphp
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">
                {{ $label }}@if ($tabErrors)<span class="pill neg" style="margin-left:6px;height:18px">{{ $tabErrors }}</span>@endif
            </button>
        @endforeach
    </div>

    <div class="builder">
        <fieldset class="builder-main" @disabled(! $canManage)>

        {{-- ================= DATA FIELDS ================= --}}
        @if ($tab === 'fields')
            <p class="lead-line">The data each page is written from. Each row of your sheet fills these fields. Mark the fields that hold checked facts: the AI may only state facts from them.</p>
            @if ($err('fields'))<p class="error" style="margin-bottom:12px">{{ $err('fields') }}</p>@endif
            <div class="stack-list">
                @foreach ($form['fields'] as $i => $f)
                    <div class="item" wire:key="f-{{ $i }}">
                        <div class="item-row">
                            <div class="field grow-2">
                                <label for="f{{ $i }}-label">Field name</label>
                                <input id="f{{ $i }}-label" class="input" wire:model.live="form.fields.{{ $i }}.label" @if($err("fields.$i.label")) aria-invalid="true" @endif>
                                @if ($err("fields.$i.label"))<p class="error">{{ $err("fields.$i.label") }}</p>@endif
                            </div>
                            <div class="field">
                                <label for="f{{ $i }}-key">Token</label>
                                <div class="token-input"><span aria-hidden="true">{</span><input id="f{{ $i }}-key" class="input mono" wire:model.live="form.fields.{{ $i }}.key" placeholder="made from the name" @if($err("fields.$i.key")) aria-invalid="true" aria-describedby="f{{ $i }}-key-e" @endif><span aria-hidden="true">}</span></div>
                                @if ($err("fields.$i.key"))<p class="error" id="f{{ $i }}-key-e">{{ $err("fields.$i.key") }}</p>@endif
                            </div>
                            <div class="field">
                                <label for="f{{ $i }}-type">Type</label>
                                <select id="f{{ $i }}-type" class="input" wire:model.live="form.fields.{{ $i }}.type">
                                    @foreach ($fieldTypes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="item-row">
                            <div class="field grow-2">
                                <label for="f{{ $i }}-ex">Example</label>
                                @if (in_array($f['type'], ['list', 'long_text']))
                                    <textarea id="f{{ $i }}-ex" class="input" rows="3" wire:model.live="form.fields.{{ $i }}.example" aria-describedby="f{{ $i }}-ex-h"></textarea>
                                @else
                                    <input id="f{{ $i }}-ex" class="input" wire:model.live="form.fields.{{ $i }}.example" aria-describedby="f{{ $i }}-ex-h">
                                @endif
                                <p class="hint" id="f{{ $i }}-ex-h">{{ $f['type'] === 'list' ? 'One item per line. Used in the preview only.' : 'Used in the preview only.' }}</p>
                            </div>
                            <div class="field grow-2">
                                <label for="f{{ $i }}-hint">Note for whoever fills the sheet</label>
                                <input id="f{{ $i }}-hint" class="input" wire:model.live="form.fields.{{ $i }}.hint">
                            </div>
                        </div>
                        <div class="item-foot">
                            <label class="check"><input type="checkbox" wire:model.live="form.fields.{{ $i }}.required"> <span>Required</span></label>
                            <label class="check"><input type="checkbox" wire:model.live="form.fields.{{ $i }}.is_fact"> <span>Holds checked facts</span></label>
                            <span class="item-actions">
                            <button type="button" class="text-action" wire:click="moveField({{ $i }}, -1)" @disabled($i === 0) aria-label="Move {{ $f['label'] ?: 'field' }} up">Up</button>
                            <button type="button" class="text-action" wire:click="moveField({{ $i }}, 1)" @disabled($i === count($form['fields']) - 1) aria-label="Move {{ $f['label'] ?: 'field' }} down">Down</button>
                            <button type="button" class="text-action neg" wire:click="removeField({{ $i }})" aria-label="Remove {{ $f['label'] ?: 'field' }}">Remove</button></span>
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn" wire:click="addField" style="margin-top:16px"><x-icon name="plus" style="width:14px;height:14px"/>Add a field</button>
        @endif

        {{-- ================= SECTIONS ================= --}}
        @if ($tab === 'sections')
            <p class="lead-line">What the AI writes, in page order. Headings and instructions may use <span class="mono">{tokens}</span> from your fields.</p>
            @if ($err('sections'))<p class="error" style="margin-bottom:12px">{{ $err('sections') }}</p>@endif
            <div class="stack-list">
                @foreach ($form['sections'] as $i => $s)
                    <div class="item" wire:key="s-{{ $i }}">
                        <div class="item-row">
                            <div class="field grow-2">
                                <label for="s{{ $i }}-h">Heading</label>
                                <input id="s{{ $i }}-h" class="input" wire:model.live="form.sections.{{ $i }}.heading" @if($err("sections.$i.heading")) aria-invalid="true" @endif>
                                @if ($err("sections.$i.heading"))<p class="error">{{ $err("sections.$i.heading") }}</p>@endif
                            </div>
                            <div class="field">
                                <label for="s{{ $i }}-k">Kind</label>
                                <select id="s{{ $i }}-k" class="input" wire:model.live="form.sections.{{ $i }}.kind">
                                    @foreach ($sectionKinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                            </div>
                            @if ($s['kind'] === 'text')
                                <div class="field narrow">
                                    <label for="s{{ $i }}-min">Fewest words</label>
                                    <input id="s{{ $i }}-min" class="input num" type="number" min="0" max="3000" wire:model.live="form.sections.{{ $i }}.min_words">
                                </div>
                                <div class="field narrow">
                                    <label for="s{{ $i }}-max">Most words</label>
                                    <input id="s{{ $i }}-max" class="input num" type="number" min="0" max="3000" wire:model.live="form.sections.{{ $i }}.max_words" @if($err("sections.$i.max_words")) aria-invalid="true" @endif>
                                    @if ($err("sections.$i.max_words"))<p class="error">{{ $err("sections.$i.max_words") }}</p>@endif
                                </div>
                            @else
                                <div class="field narrow">
                                    <label for="s{{ $i }}-n">{{ $s['kind'] === 'faq' ? 'Questions' : 'Points' }}</label>
                                    <input id="s{{ $i }}-n" class="input num" type="number" min="1" max="30" wire:model.live="form.sections.{{ $i }}.items">
                                </div>
                            @endif
                        </div>
                        <div class="field">
                            <label for="s{{ $i }}-i">Instructions for the AI</label>
                            <textarea id="s{{ $i }}-i" class="input" rows="2" wire:model.live="form.sections.{{ $i }}.instructions" @if($err("sections.$i.instructions")) aria-invalid="true" @endif></textarea>
                            @if ($err("sections.$i.instructions"))<p class="error">{{ $err("sections.$i.instructions") }}</p>@endif
                        </div>
                        <div class="item-foot">
                            <span class="meta mono">{{ $s['key'] ?: 'key made on save' }}</span>
                            <span class="item-actions">
                            <button type="button" class="text-action" wire:click="moveSection({{ $i }}, -1)" @disabled($i === 0) aria-label="Move section up">Up</button>
                            <button type="button" class="text-action" wire:click="moveSection({{ $i }}, 1)" @disabled($i === count($form['sections']) - 1) aria-label="Move section down">Down</button>
                            <button type="button" class="text-action neg" wire:click="removeSection({{ $i }})" aria-label="Remove section">Remove</button></span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
                <button type="button" class="btn" wire:click="addSection('text')"><x-icon name="plus" style="width:14px;height:14px"/>Paragraphs</button>
                <button type="button" class="btn" wire:click="addSection('list')"><x-icon name="plus" style="width:14px;height:14px"/>List of points</button>
                <button type="button" class="btn" wire:click="addSection('faq')"><x-icon name="plus" style="width:14px;height:14px"/>Questions and answers</button>
            </div>
        @endif

        {{-- ================= BASICS AND ADDRESS ================= --}}
        @if ($tab === 'address')
            <div class="settings-row" style="padding-top:0">
                <div><h2>About this page type</h2><p class="desc">Only active page types can be used for new pages.</p></div>
                <div class="settings-panel">
                    <div class="field"><label for="pt-name">Name</label><input id="pt-name" class="input" wire:model.live="form.name" @if($err('name')) aria-invalid="true" @endif>@if($err('name'))<p class="error">{{ $err('name') }}</p>@endif</div>
                    <div class="field"><label for="pt-desc">Description</label><input id="pt-desc" class="input" wire:model.live="form.description"></div>
                    <div class="field"><label for="pt-status">Status</label>
                        <select id="pt-status" class="input" wire:model.live="form.status"><option value="draft">Draft</option><option value="active">Active</option></select>
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div><h2>Address</h2><p class="desc">Each page's address on your website. Use <span class="mono">{tokens}</span>; their values become lowercase words joined by dashes.</p></div>
                <div class="settings-panel">
                    <div class="field">
                        <label for="pt-url">Address pattern</label>
                        <input id="pt-url" class="input mono" wire:model.live="form.url_pattern" @if($err('url_pattern')) aria-invalid="true" aria-describedby="pt-url-e" @endif>
                        @if ($err('url_pattern'))<p class="error" id="pt-url-e">{{ $err('url_pattern') }}</p>@endif
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div><h2>Search snippet</h2><p class="desc">What Google shows. Built from the same tokens, plus <span class="mono">{company}</span>.</p></div>
                <div class="settings-panel">
                    @foreach (['h1_pattern' => 'Page heading (H1)', 'title_pattern' => 'Meta title', 'keyword_pattern' => 'Focus keyword'] as $k => $l)
                        <div class="field"><label for="seo-{{ $k }}">{{ $l }}</label><input id="seo-{{ $k }}" class="input" wire:model.live="form.seo.{{ $k }}" @if($err("seo.$k")) aria-invalid="true" @endif>@if($err("seo.$k"))<p class="error">{{ $err("seo.$k") }}</p>@endif</div>
                    @endforeach
                    <div class="field"><label for="seo-dh">How to write the meta description</label><textarea id="seo-dh" class="input" rows="2" wire:model.live="form.seo.description_hint"></textarea></div>
                    <div class="two">
                        <div class="field"><label for="seo-tm">Title, most characters</label><input id="seo-tm" type="number" class="input num" wire:model.live="form.seo.title_max"></div>
                        <div class="field"><label for="seo-dm">Description, most characters</label><input id="seo-dm" type="number" class="input num" wire:model.live="form.seo.description_max"></div>
                    </div>
                </div>
            </div>
        @endif

        {{-- ================= WRITING BRIEF ================= --}}
        @if ($tab === 'writing')
            <div class="settings-row" style="padding-top:0">
                <div><h2>Writing brief</h2><p class="desc">Sent with every page. Say who you are and how you sound; the rules tab covers what is never allowed.</p></div>
                <div class="settings-panel">
                    <div class="field"><label for="w-about">About your company</label><textarea id="w-about" class="input" rows="3" wire:model.live="form.writing.about" placeholder="What you do, since when, where. Facts only."></textarea></div>
                    <div class="field"><label for="w-aud">Readers</label><input id="w-aud" class="input" wire:model.live="form.writing.audience"></div>
                    <div class="field"><label for="w-voice">Voice</label><textarea id="w-voice" class="input" rows="2" wire:model.live="form.writing.voice"></textarea></div>
                    <div class="field"><label for="w-lang">Language</label><input id="w-lang" class="input" style="max-width:240px" wire:model.live="form.writing.language">
                        @if (! str_starts_with(mb_strtolower(trim($form['writing']['language'] ?? '')), 'english'))<p class="hint">The checks for boasts, promises, delivery times and unproven claims know English words only. In this language numbers, facts, length, copies and your banned words are checked; read the rest with extra care.</p>@endif</div>
                    <div class="field"><label for="w-extra">One more instruction</label><textarea id="w-extra" class="input" rows="2" wire:model.live="form.writing.extra" placeholder="For example: write prices in pounds with VAT included."></textarea></div>
                </div>
            </div>
        @endif

        {{-- ================= RULES ================= --}}
        @if ($tab === 'rules')
            <div class="settings-row" style="padding-top:0">
                <div><h2>Never allowed</h2><p class="desc">A page that breaks one of these goes back to the AI to fix before anyone reviews it.</p></div>
                <div class="settings-panel">
                    @foreach ([
                        'no_hype' => ['No boasts', '"The best", "leading", "number one", "world-class", "premium quality".'],
                        'no_promises' => ['No promises', '"Guaranteed", "always on time", "never late", "risk-free".'],
                        'delivery_times_need_data' => ['Times only from the data', 'Delivery or response times only when the row gives one, and always with "usually".'],
                        'claims_need_data' => ['Claims only from the data', 'Certificates, standards, warranties, fire ratings only when the row names them.'],
                        'numbers_need_data' => ['Numbers only from the data', 'A size, price or year that is not in the row is taken out.'],
                        'no_long_dashes' => ['No long dashes', 'They read as AI writing. Commas, full stops and hyphens take their place.'],
                    ] as $k => [$t, $d])
                        <div class="switch-row">
                            <div><label for="r-{{ $k }}" style="font-weight:500">{{ $t }}</label><p class="hint">{{ $d }}</p></div>
                            <input id="r-{{ $k }}" type="checkbox" class="switch" wire:model.live="form.rules.{{ $k }}">
                        </div>
                    @endforeach
                    <div class="field" style="margin-top:16px">
                        <label for="r-banned">Banned words</label>
                        <textarea id="r-banned" class="input" rows="3" wire:model.live="form.rules.banned_words" aria-describedby="r-banned-h"></textarea>
                        <p class="hint" id="r-banned-h">One per line or separated by commas. Competitor names, words your sector cannot use.</p>
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div><h2>Found by Google and AI</h2><p class="desc">What helps search engines, ChatGPT and other assistants to find a page and quote it.</p></div>
                <div class="settings-panel">
                    @foreach ([
                        'keyword_placed' => ['Focus keyword in the right places', 'Word for word in the title, the description and the first question.'],
                        'google_questions' => ['Questions people really ask', 'At least half come from Google searches about the subject, not from the AI.'],
                        'second_look' => ['Second look by the AI', 'It reads the page again as a strict editor and corrects it. One or two more requests on your AI account for each page.'],
                    ] as $k => [$t, $d])
                        <div class="switch-row">
                            <div><label for="r-{{ $k }}" style="font-weight:500">{{ $t }}</label><p class="hint">{{ $d }}</p></div>
                            <input id="r-{{ $k }}" type="checkbox" class="switch" wire:model.live="form.rules.{{ $k }}">
                        </div>
                    @endforeach
                    <div class="field" style="margin-top:16px">
                        <label for="r-about">Every question and answer is about</label>
                        <select id="r-about" class="input" wire:model.live="form.rules.about_field" aria-describedby="r-about-h">
                            <option value="">Not checked</option>
                            @foreach ($form['fields'] as $f)
                                @if (($f['key'] ?? '') !== '' && ($f['type'] ?? '') === 'text')
                                    <option value="{{ $f['key'] }}">{{ $f['label'] }}</option>
                                @endif
                            @endforeach
                        </select>
                        <p class="hint" id="r-about-h">For city pages, choose the city. Answers that would fit any city are sent back.</p>
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div><h2>Size and checks</h2><p class="desc">Below these, the page is flagged for the AI or for the reviewer.</p></div>
                <div class="settings-panel">
                    <div class="two">
                        <div class="field"><label for="r-min">Fewest words on the page</label><input id="r-min" type="number" class="input num" wire:model.live="form.rules.min_words"></div>
                        <div class="field"><label for="r-facts">Facts each page must use</label><input id="r-facts" type="number" class="input num" wire:model.live="form.rules.facts_required" @if($err('rules.facts_required')) aria-invalid="true" @endif>@if($err('rules.facts_required'))<p class="error">{{ $err('rules.facts_required') }}</p>@endif</div>
                        <div class="field"><label for="r-kw">Focus keyword, most uses</label><input id="r-kw" type="number" class="input num" wire:model.live="form.rules.keyword_max_uses"></div>
                        <div class="field"><label for="r-faq">Answer, fewest words</label><input id="r-faq" type="number" class="input num" wire:model.live="form.rules.faq_answer_min_words"></div>
                        <div class="field"><label for="r-sim">Flag pages more alike than (%)</label><input id="r-sim" type="number" class="input num" wire:model.live="form.rules.similarity_flag" aria-describedby="r-sim-h"><p class="hint" id="r-sim-h">Compared with your other pages once they exist.</p></div>
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div><h2>Try the rules</h2><p class="desc">Paste any text, for example a page you wrote before, and see what these rules would flag.</p></div>
                <div class="settings-panel">
                    <div class="field">
                        <label for="r-sample">Text to check</label>
                        <textarea id="r-sample" class="input" rows="5" wire:model.live="sample" placeholder="Our team is the best in the city and delivery is guaranteed within 2 days."></textarea>
                    </div>
                    @if ($this->sampleIssues !== null)
                        <div class="rows" style="margin-top:8px" aria-live="polite">
                            @forelse ($this->sampleIssues['issues'] as $is)
                                <div class="row" style="min-height:40px;padding:8px 0"><span class="pill {{ $is['level'] === 'must' ? 'neg' : 'warn' }}">{{ $is['level'] === 'must' ? 'Must fix' : 'Note' }}</span><span class="grow">{{ $is['message'] }}</span></div>
                            @empty
                                <p class="notice ok">Nothing flagged in {{ $this->sampleIssues['words'] }} words.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
            </div>
        @endif
        </fieldset>

        {{-- ================= PREVIEW ================= --}}
        <aside class="rail" aria-labelledby="pv-h">
            <section class="panel">
                <header><h2 id="pv-h">Preview</h2><span class="meta">With the example data</span></header>
                @if (! $p)
                    <p class="empty">Fix the marked fields to see the preview.</p>
                @else
                    @if ($p['missingExamples'])
                        <p class="notice" style="margin-bottom:12px">No example for {{ implode(', ', $p['missingExamples']) }}. The preview shows a gap there.</p>
                    @endif
                    <div class="snippet">
                        <p class="mono snippet-url">{{ $p['prompt']['url'] }}</p>
                        <p class="snippet-title">{{ $p['title'] }}</p>
                        <p class="meta num">{{ mb_strlen($p['title']) }} of {{ $p['type']['seo']['title_max'] }} characters @if(mb_strlen($p['title']) > $p['type']['seo']['title_max'])<span style="color:var(--negative)">· too long</span>@endif</p>
                    </div>
                    <p class="label" style="margin-top:16px">{{ $p['prompt']['h1'] }}</p>
                    <ol class="page-outline">
                        @foreach ($p['type']['sections'] as $s)
                            <li>
                                <span>{{ \App\PageTypes\PageTypeSchema::fill($s['heading'], $p['row']) }}</span>
                                <span class="meta num">{{ match ($s['kind']) { 'text' => ($s['min_words'] ?: '?').'–'.($s['max_words'] ?: '?').' words', 'list' => $s['items'].' points', 'faq' => $s['items'].' questions' } }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="meta" style="margin-top:12px">At least {{ $p['type']['rules']['min_words'] }} words, {{ $p['type']['rules']['facts_required'] }} facts from the data.</p>
                    <details class="prompt" style="margin-top:16px">
                        <summary>What the AI is told</summary>
                        <pre>{{ $p['prompt']['system'] }}

{{ $p['prompt']['user'] }}</pre>
                    </details>
                @endif
            </section>
        </aside>
    </div>
</div>
