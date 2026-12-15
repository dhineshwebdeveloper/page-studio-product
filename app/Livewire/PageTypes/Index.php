<?php

namespace App\Livewire\PageTypes;

use App\Models\ActivityLog;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use App\PageTypes\Starters;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Page types')]
class Index extends Component
{
    public bool $choosing = false;

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $this->choosing = request()->boolean('new') && auth()->user()->can('workspace.manage');
    }

    public function create(string $starter)
    {
        $this->authorize('workspace.manage');
        $data = Starters::get($starter);
        abort_unless($data, 404);

        $type = new PageType(PageTypeSchema::normalize($data));
        $type->created_by = $type->updated_by = auth()->id();
        $type->save();
        ActivityLog::record('page_type.created', "Created the page type {$type->name}", ['page_type' => $type->public_id]);

        return $this->redirectRoute('page-types.edit', $type);
    }

    public function duplicate(string $publicId)
    {
        $this->authorize('workspace.manage');
        $source = PageType::where('public_id', $publicId)->firstOrFail();

        $copy = $source->replicate(['public_id', 'version', 'created_by', 'updated_by']);
        $copy->name = mb_substr('Copy of '.$source->name, 0, 120);
        $copy->status = 'draft';
        $copy->created_by = $copy->updated_by = auth()->id();
        $copy->save();
        ActivityLog::record('page_type.duplicated', "Copied the page type {$source->name}", ['page_type' => $copy->public_id]);

        return $this->redirectRoute('page-types.edit', $copy);
    }

    public function archive(string $publicId): void
    {
        $this->authorize('workspace.manage');
        $type = PageType::where('public_id', $publicId)->firstOrFail();
        $type->delete();
        ActivityLog::record('page_type.archived', "Archived the page type {$type->name}", ['page_type' => $type->public_id]);
        $this->dispatch('notify', message: "{$type->name} was archived.");
    }

    public function render()
    {
        return view('livewire.page-types.index', [
            'types' => PageType::with('editor')->orderByDesc('status')->orderBy('name')->get(),
            'starters' => Starters::all(),
            'canManage' => auth()->user()->can('workspace.manage'),
        ]);
    }
}
