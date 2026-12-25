<?php

namespace App\Livewire\Data;

use App\Data\DataException;
use App\Data\SheetSync;
use App\Models\ActivityLog;
use App\Models\DataSource;
use App\Models\Page;
use App\Models\PageType;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Data')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    /** Read a Google Sheet again with the column matches it was set up with. */
    public function sync(string $publicId): void
    {
        $this->authorize('pages.edit');
        $source = DataSource::with('pageType')->where('public_id', $publicId)->where('kind', 'sheet')->firstOrFail();

        try {
            $result = SheetSync::run($source);
        } catch (DataException $e) {
            $this->dispatch('notify', message: 'Not synced: '.$e->getMessage());

            return;
        }
        $this->dispatch('notify', message: "{$result['added']} added, {$result['updated']} updated, {$result['skipped']} skipped.");
    }

    public function toggleDaily(string $publicId): void
    {
        $this->authorize('pages.edit');
        $source = DataSource::where('public_id', $publicId)->where('kind', 'sheet')->firstOrFail();
        $source->update(['auto_sync' => ! $source->auto_sync]);
        ActivityLog::record('data.daily', ($source->auto_sync ? 'Turned on' : 'Turned off')." the daily sync of {$source->name}");
        $this->dispatch('notify', message: $source->auto_sync ? 'This sheet is read every night.' : 'This sheet is only read when you press "Sync now".');
    }

    public function remove(string $publicId): void
    {
        $this->authorize('pages.edit');
        $source = DataSource::where('public_id', $publicId)->firstOrFail();
        $source->delete();
        ActivityLog::record('data.removed', "Removed the data source {$source->name}");
        $this->dispatch('notify', message: "{$source->name} was removed. Its pages stay.");
    }

    public function render()
    {
        return view('livewire.data.index', [
            'sources' => DataSource::with('pageType')->withCount('pages')->latest('id')->get(),
            'canEdit' => auth()->user()->can('pages.edit'),
            'hasTypes' => PageType::exists(),
            'byHand' => Page::whereNull('data_source_id')->count(),
        ]);
    }
}
