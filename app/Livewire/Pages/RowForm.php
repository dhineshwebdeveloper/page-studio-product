<?php

namespace App\Livewire\Pages;

use App\Data\DataException;
use App\Data\RowData;
use App\Data\RowImporter;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SeoIdea;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\Starters;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One data row typed in by hand, or the data of an existing page. */
class RowForm extends Component
{
    #[Locked]
    public ?string $pageId = null;

    /** The idea of the content plan this page is made from. */
    #[Locked]
    public ?int $ideaId = null;

    public string $typeId = '';

    /** @var array<string, string> list fields as one item per line */
    public array $values = [];

    public function mount(?Page $page = null): void
    {
        $this->authorize('pages.edit');
        if ($page?->exists) {
            $page->load('pageType');
            $this->pageId = $page->public_id;
            $this->typeId = $page->pageType->public_id;
            $this->values = array_map(fn ($v) => is_array($v) ? implode("\n", $v) : $v, $page->values);

            return;
        }
        if ($idea = SeoIdea::where('action', 'new')->whereNull('page_id')->find((int) request()->query('idea'))) {
            $this->ideaId = $idea->id;
            if ($guide = self::guide()) {
                $this->typeId = $guide->public_id;
                $this->values = Starters::fromIdea($idea->title, $idea->brief);

                return;
            }
        }
        $asked = PageType::where('public_id', (string) request()->query('type'))->value('public_id');
        $this->typeId = $asked ?? PageType::orderByRaw("status = 'active' desc")->orderBy('name')->value('public_id') ?? '';
    }

    /** An active page type that has the fields a brief fills. */
    private static function guide(): ?PageType
    {
        return PageType::where('status', 'active')->orderBy('id')->get()->first(fn ($t) => ! array_diff(['topic', 'search', 'points', 'facts'], array_column($t->fields, 'key')));
    }

    /** Set up "Article or guide", so that the brief has a place to go. */
    public function useGuide(): void
    {
        $this->authorize('workspace.manage');
        $idea = SeoIdea::findOrFail($this->ideaId);
        if (! $guide = self::guide()) {
            $guide = new PageType(PageTypeSchema::normalize(['status' => 'active'] + Starters::get('guide')));
            $guide->created_by = $guide->updated_by = auth()->id();
            $guide->save();
            ActivityLog::record('page_type.created', "Created the page type {$guide->name}", ['page_type' => $guide->public_id]);
        }
        $this->typeId = $guide->public_id;
        $this->values = Starters::fromIdea($idea->title, $idea->brief);
        unset($this->type);
    }

    #[Computed]
    public function type(): ?PageType
    {
        return PageType::withTrashed()->where('public_id', $this->typeId)->first();
    }

    public function save(bool $another = false)
    {
        $this->authorize('pages.edit');
        $this->resetErrorBag();
        abort_unless($this->type && ($this->pageId || ! $this->type->trashed()), 404);

        $type = $this->type->definition();
        $values = [];
        foreach ($type['fields'] as $f) {
            $values[$f['key']] = RowData::clean($f, $this->values[$f['key']] ?? '');
        }
        $page = $this->pageId
            ? Page::where('public_id', $this->pageId)->firstOrFail()
            : new Page(['page_type_id' => $this->type->id, 'values' => []]);
        if ($page->status->isBusy()) {
            $this->addError('form', 'This page is being written or published now. Change the data when that is done.');

            return null;
        }
        try {
            $identity = RowData::identity($type, $values, app(CurrentWorkspace::class)->require()->name);
        } catch (DataException $e) {
            $this->addError('form', $e->getMessage());

            return null;
        }
        if ($page->isOnline() && RowData::addressValues($type, $values) === RowData::addressValues($type, $page->values)) {
            $identity['url_path'] = $page->url_path; // Only the pattern changed since.
        }
        if (Page::where('url_path', $identity['url_path'])->when($page->exists, fn ($q) => $q->whereKeyNot($page->id))->exists()) {
            $this->addError('form', "Another page already has the address {$identity['url_path']}.");

            return null;
        }

        if ($page->isOnline() && $identity['url_path'] !== $page->url_path) {
            $this->addError('form', 'This changes the address of a page that is online. Take the page offline first.');

            return null;
        }

        $isNew = ! $page->exists;
        if ($isNew) {
            $page->created_by = auth()->id();
        }
        RowImporter::apply($page, $type, $values, $identity);
        $page->save();
        if ($isNew && $this->ideaId) {
            // Gone when someone made a new plan meanwhile. The page is made all the same.
            SeoIdea::whereKey($this->ideaId)->update(['page_id' => $page->id, 'status' => 'done']);
            $this->ideaId = null;
        }
        ActivityLog::record($isNew ? 'page.added' : 'page.data_changed', ($isNew ? 'Added the page ' : 'Changed the data of ').$page->title, ['page' => $page->public_id]);

        if ($another) {
            $this->values = [];
            $this->dispatch('notify', message: "{$page->title} was added.");

            return null;
        }

        return $this->redirectRoute('pages.show', $page);
    }

    public function render()
    {
        return view('livewire.pages.row-form', [
            'idea' => $this->ideaId ? SeoIdea::find($this->ideaId) : null, 'hasGuide' => ! $this->ideaId || self::guide() !== null, 'canManage' => auth()->user()->can('workspace.manage'),
            'types' => PageType::orderBy('name')->get(['id', 'workspace_id', 'public_id', 'name', 'status']),
        ])->title($this->pageId ? 'Page data' : 'Add a page');
    }
}
