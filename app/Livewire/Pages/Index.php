<?php

namespace App\Livewire\Pages;

use App\Enums\PageStatus;
use App\Models\ActivityLog;
use App\Models\DataSource;
use App\Models\Page;
use App\Models\PageType;
use App\Publishing\PublishQueue;
use App\Writing\WriteQueue;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Pages')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $stage = '';

    #[Url]
    public string $type = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var list<string> public ids */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['stage', 'type', 'search'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function updatedPaginators(): void
    {
        $this->selected = [];
    }

    /** Write the selected pages, or every ready page in the current filter. */
    public function write(): void
    {
        $this->authorize('pages.edit');
        if ($why = WriteQueue::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        $count = WriteQueue::addAll($this->target());
        $this->selected = [];
        $this->dispatch('notify', message: $count ? "$count ".str('page')->plural($count).' sent to the AI.' : 'None of these can be written: the data is not complete, the page type is a draft, or they are already written.');
    }

    /** Put the selected approved pages online, or every approved page in the current filter. */
    public function publish(): void
    {
        $this->authorize('pages.publish');
        if ($why = PublishQueue::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        $count = PublishQueue::addAll($this->target());
        $this->selected = [];
        $this->dispatch('notify', message: $count ? "$count ".str('page')->plural($count).' on the way to your website.' : 'None of these are approved.');
    }

    /** The data is here and the recipe was looked at: let the AI use it. */
    public function activate(string $type): void
    {
        $this->authorize('workspace.manage');
        $pageType = PageType::where('public_id', $type)->firstOrFail();
        $pageType->update(['status' => 'active']);
        ActivityLog::record('page_type.updated', "Switched on the page type {$pageType->name}", ['page_type' => $pageType->public_id]);
        $this->dispatch('notify', message: "{$pageType->name} is active. Its pages can be written now.");
    }

    public function stop(): void
    {
        $this->authorize('pages.edit');
        $count = WriteQueue::stop($this->filtered());
        $this->dispatch('notify', message: "$count ".str('page')->plural($count).' taken out of the queue.');
    }

    /** Only rows without text can be deleted in bulk. A written page is deleted on its own screen. */
    public function deleteSelected(): void
    {
        $this->authorize('pages.edit');
        $gone = Page::whereIn('public_id', $this->selected)->whereNull('content')->whereIn('status', [PageStatus::Waiting, PageStatus::Failed]);
        DataSource::forget((clone $gone)->get(['id', 'workspace_id', 'data_source_id', 'url_path']));
        $count = $gone->delete();
        $kept = count($this->selected) - $count;
        $this->selected = [];
        if ($count) {
            ActivityLog::record('pages.deleted', "Deleted $count ".str('page')->plural($count).' that had no text yet');
        }
        $this->dispatch('notify', message: "$count deleted.".($kept ? " $kept kept: they have text or are being written." : ''));
    }

    private function target(): Builder
    {
        return $this->selected ? Page::whereIn('public_id', $this->selected) : $this->filtered();
    }

    private function filtered(bool $withStage = true): Builder
    {
        $stage = PageStatus::stages()[$this->stage] ?? null;
        $term = trim($this->search);

        return Page::query()
            ->when($withStage && $stage, fn ($q) => $q->whereIn('status', $stage['statuses']))
            ->when($this->type !== '', fn ($q) => $q->whereHas('pageType', fn ($t) => $t->where('public_id', $this->type)))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('url_path', 'like', $like));
            });
    }

    public function render()
    {
        $counts = $this->filtered(false)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $stages = [];
        foreach (PageStatus::stages() as $key => $s) {
            $stages[$key] = ['label' => $s['label'], 'count' => (int) $counts->only(array_column($s['statuses'], 'value'))->sum()];
        }

        return view('livewire.pages.index', [
            'pages' => $this->filtered()->select(['id', 'workspace_id', 'public_id', 'page_type_id', 'title', 'url_path', 'status', 'problems', 'issues', 'error', 'words', 'similarity', 'data_changed', 'publish_error', 'live_url', 'updated_at'])
                ->with('pageType')->latest('updated_at')->latest('id')->paginate(50),
            'stages' => $stages,
            'total' => (int) $counts->sum(),
            'queued' => (int) ($counts['queued'] ?? 0),
            'approved' => $this->filtered()->where('status', PageStatus::Approved)->count(),
            'busy' => (int) $counts->only(['queued', 'writing', 'publishing'])->sum() > 0,
            'canPublish' => auth()->user()->can('pages.publish'),
            'noSite' => PublishQueue::blocked(),
            'drafts' => PageType::where('status', '!=', 'active')->whereHas('pages', fn ($q) => $q->where('status', PageStatus::Waiting))->get(['id', 'workspace_id', 'public_id', 'name']),
            'canManage' => auth()->user()->can('workspace.manage'),
            'incomplete' => (clone $this->filtered(false))->where('status', PageStatus::Waiting)->whereJsonLength('problems', '>', 0)->count(),
            'ready' => WriteQueue::writable($this->filtered())->count(),
            'types' => PageType::orderBy('name')->get(['id', 'workspace_id', 'public_id', 'name']),
            'canEdit' => auth()->user()->can('pages.edit'),
            'blocked' => WriteQueue::blocked(),
        ]);
    }
}
