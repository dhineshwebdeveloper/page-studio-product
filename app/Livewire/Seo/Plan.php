<?php

namespace App\Livewire\Seo;

use App\Jobs\MakeSeoPlan;
use App\Models\ActivityLog;
use App\Models\SeoIdea;
use App\Support\CurrentWorkspace;
use App\Writing\WriteQueue;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Which pages to make or improve next, with a brief for each. */
#[Title('Content plan')]
class Plan extends Component
{
    public bool $closed = false;

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function make(): void
    {
        $this->authorize('pages.edit');
        if ($why = WriteQueue::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        MakeSeoPlan::start(app(CurrentWorkspace::class)->require()->id);
    }

    public function decide(int $id, string $status): void
    {
        $this->authorize('pages.edit');
        abort_unless(in_array($status, ['open', 'done', 'dismissed'], true), 422);
        $idea = SeoIdea::findOrFail($id);
        $idea->update(['status' => $status]);
        if ($status === 'done') {
            ActivityLog::record('seo.plan', "Done from the content plan: {$idea->title}");
        }
    }

    public function render()
    {
        $state = MakeSeoPlan::state(app(CurrentWorkspace::class)->require()->id);

        return view('livewire.seo.plan', [
            'ideas' => SeoIdea::with('page')->when($this->closed, fn ($q) => $q->where('status', '!=', 'open'), fn ($q) => $q->where('status', 'open'))->orderBy('id')->limit(100)->get(),
            'counts' => ['open' => SeoIdea::where('status', 'open')->count(), 'closed' => SeoIdea::where('status', '!=', 'open')->count()],
            'running' => $state === 'running', 'error' => $state === 'running' ? null : $state,
            'blocked' => WriteQueue::blocked(), 'canEdit' => auth()->user()->can('pages.edit'),
        ]);
    }
}
