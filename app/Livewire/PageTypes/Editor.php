<?php

namespace App\Livewire\PageTypes;

use App\Data\RowData;
use App\Models\ActivityLog;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\PromptBuilder;
use App\PageTypes\RuleChecker;
use App\Support\CurrentWorkspace;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page-type builder. The whole page type is edited as one array ($form) and saved at once;
 * the preview on the right is rebuilt from the unsaved form on every change.
 */
class Editor extends Component
{
    #[Locked]
    public string $typeId = '';

    public array $form = [];

    public string $tab = 'fields';

    public string $sample = '';

    #[Locked]
    public string $savedHash = '';

    /** After a failed save, errors are checked again on every change so they clear as they are fixed. */
    #[Locked]
    public bool $recheck = false;

    public function mount(PageType $pageType): void
    {
        $this->authorize('workspace.view');
        $this->typeId = $pageType->public_id;
        $this->fill(['form' => $this->formFrom($pageType)]);
        $this->savedHash = $this->hash();
    }

    // ---------- fields
    public function addField(): void
    {
        $this->form['fields'][] = ['key' => '', 'label' => '', 'type' => 'text', 'required' => false, 'is_fact' => false, 'hint' => '', 'example' => ''];
    }

    public function removeField(int $i): void
    {
        unset($this->form['fields'][$i]);
        $this->form['fields'] = array_values($this->form['fields']);
        $this->resetErrorBag();
    }

    public function moveField(int $i, int $by): void
    {
        $this->form['fields'] = $this->move($this->form['fields'], $i, $by);
    }

    // ---------- sections
    public function addSection(string $kind = 'text'): void
    {
        $kind = array_key_exists($kind, PageTypeSchema::SECTION_KINDS) ? $kind : 'text';
        $this->form['sections'][] = ['key' => '', 'heading' => '', 'kind' => $kind, 'instructions' => '', 'min_words' => $kind === 'text' ? 120 : 0, 'max_words' => $kind === 'text' ? 200 : 0, 'items' => $kind === 'text' ? 0 : 5];
    }

    public function removeSection(int $i): void
    {
        unset($this->form['sections'][$i]);
        $this->form['sections'] = array_values($this->form['sections']);
        $this->resetErrorBag();
    }

    public function moveSection(int $i, int $by): void
    {
        $this->form['sections'] = $this->move($this->form['sections'], $i, $by);
    }

    // ---------- save
    public function save(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        try {
            $clean = PageTypeSchema::normalize($this->form);
        } catch (ValidationException $e) {
            $this->recheck = true;
            $this->showErrors($e);
            $this->tab = $this->tabFor(array_key_first($e->errors()));
            $this->dispatch('notify', message: 'Not saved: '.count($e->errors()).' '.str('thing')->plural(count($e->errors())).' to fix.');

            return;
        }

        $type = $this->type();
        // MySQL reorders JSON keys, so compare content, not the stored text.
        $changed = array_keys(array_filter($clean, fn ($v, $k) => self::canonical($v) !== self::canonical($type->getAttribute($k)), ARRAY_FILTER_USE_BOTH));
        if (array_intersect($changed, ['url_pattern', 'fields', 'seo', 'sections', 'writing', 'rules'])) {
            $type->version++;
        }
        $type->fill(array_intersect_key($clean, array_flip($changed)));
        $type->updated_by = auth()->id();
        $type->save();
        if (array_intersect($changed, ['url_pattern', 'fields', 'seo', 'rules'])) {
            RowData::refresh($type, app(CurrentWorkspace::class)->require()->name);
        }

        $this->form = $this->formFrom($type);
        $this->savedHash = $this->hash();
        $this->recheck = false;
        if ($changed) {
            ActivityLog::record('page_type.updated', "Updated the page type {$type->name}", ['page_type' => $type->public_id, 'changed' => $changed, 'version' => $type->version]);
        }
        $online = in_array('url_pattern', $changed, true) ? $type->pages()->whereNotNull('live_revision')->count() : 0;
        $this->dispatch('notify', message: $online ? "Saved. $online ".str('page')->plural($online).' already online keep the old address.' : 'Saved.');
    }

    #[Computed]
    public function dirty(): bool
    {
        return $this->hash() !== $this->savedHash;
    }

    /** Preview from the unsaved form. Null when the form does not validate yet (the errors say why). */
    #[Computed]
    public function preview(): ?array
    {
        // Items still being filled in (no name, no heading) are left out of the preview, not treated as errors.
        $form = $this->form;
        $form['fields'] = array_values(array_filter($form['fields'], fn ($f) => trim((string) ($f['label'] ?? '')) !== '' || trim((string) ($f['key'] ?? '')) !== ''));
        $form['sections'] = array_values(array_filter($form['sections'], fn ($s) => trim((string) ($s['heading'] ?? '')) !== ''));
        try {
            $clean = PageTypeSchema::normalize($form);
        } catch (ValidationException) {
            return null;
        }
        $company = app(CurrentWorkspace::class)->require()->name;
        $row = PageTypeSchema::exampleRow($clean['fields'], $company);
        $prompt = PromptBuilder::build($clean, $row, $company);

        return [
            'type' => $clean,
            'row' => $row,
            'prompt' => $prompt,
            'title' => PageTypeSchema::fill($clean['seo']['title_pattern'], $row),
            'missingExamples' => collect($clean['fields'])->filter(fn ($f) => $f['required'] && trim($f['example']) === '')->pluck('label')->all(),
        ];
    }

    #[Computed]
    public function sampleIssues(): ?array
    {
        if (trim($this->sample) === '' || ! $this->preview) {
            return null;
        }

        return RuleChecker::check($this->preview['type'], ['sections' => ['sample' => $this->sample]], $this->preview['row'], false);
    }

    public function render()
    {
        if ($this->recheck) {
            $this->resetErrorBag();
            try {
                PageTypeSchema::normalize($this->form);
                $this->recheck = false;
            } catch (ValidationException $e) {
                $this->showErrors($e);
            }
        }

        return view('livewire.page-types.editor', [
            'type' => $this->type(),
            'canManage' => auth()->user()->can('workspace.manage'),
            'fieldTypes' => PageTypeSchema::FIELD_TYPES,
            'sectionKinds' => PageTypeSchema::SECTION_KINDS,
        ])->title($this->form['name'] ?: 'Page type');
    }

    // ---------- helpers
    private function type(): PageType
    {
        return PageType::with('editor')->where('public_id', $this->typeId)->firstOrFail();
    }

    private function formFrom(PageType $t): array
    {
        $rules = array_merge(PageTypeSchema::defaultRules(), $t->rules ?? []);
        $rules['banned_words'] = implode("\n", (array) $rules['banned_words']);

        return [
            'name' => $t->name,
            'description' => (string) $t->description,
            'status' => $t->status,
            'url_pattern' => $t->url_pattern,
            'fields' => array_values($t->fields ?? []),
            'seo' => array_merge(PageTypeSchema::defaultSeo(), $t->seo ?? []),
            'sections' => array_values($t->sections ?? []),
            'writing' => array_merge(PageTypeSchema::defaultWriting(), $t->writing ?? []),
            'rules' => $rules,
        ];
    }

    private function showErrors(ValidationException $e): void
    {
        foreach ($e->errors() as $key => $messages) {
            $this->addError('form.'.$key, $messages[0]);
        }
    }

    private static function canonical(mixed $v): string
    {
        $sort = function ($v) use (&$sort) {
            if (! is_array($v)) {
                return $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($sort, $v);
        };

        return json_encode($sort($v));
    }

    private function hash(): string
    {
        return md5(json_encode($this->form));
    }

    private function move(array $list, int $i, int $by): array
    {
        $j = $i + $by;
        if (! isset($list[$i], $list[$j])) {
            return $list;
        }
        [$list[$i], $list[$j]] = [$list[$j], $list[$i]];

        return array_values($list);
    }

    private function tabFor(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'fields') => 'fields',
            str_starts_with($key, 'sections') => 'sections',
            str_starts_with($key, 'rules') => 'rules',
            str_starts_with($key, 'writing') => 'writing',
            default => 'address',
        };
    }
}
