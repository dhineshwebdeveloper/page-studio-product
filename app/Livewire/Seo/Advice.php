<?php

namespace App\Livewire\Seo;

use App\Jobs\WriteAdvice;
use App\Models\ActivityLog;
use App\Models\SearchDay;
use App\Models\SearchUpdate;
use App\Models\SeoAdvice;
use App\Support\CurrentWorkspace;
use App\Writing\WriteQueue;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The AI advisor: what to do next, and what the search engines changed. */
#[Title('Advisor')]
class Advice extends Component
{
    /** Every Monday by itself. */
    public bool $agent = false;

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $this->agent = (bool) (app(CurrentWorkspace::class)->require()->seo['agent'] ?? false);
    }

    public function updatedAgent(): void
    {
        $this->authorize('workspace.manage');
        $w = app(CurrentWorkspace::class)->require();
        $w->forceFill(['seo' => ['agent' => $this->agent] + ($w->seo ?? [])])->save();
        ActivityLog::record('seo.agent', $this->agent ? 'Switched the weekly advisor on' : 'Switched the weekly advisor off');
        $this->dispatch('notify', message: $this->agent ? 'New advice comes every Monday.' : 'The advisor only works when you ask it.');
    }

    public function write(): void
    {
        $this->authorize('pages.edit');
        if ($why = WriteQueue::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        WriteAdvice::start(app(CurrentWorkspace::class)->require()->id);
    }

    public function tick(int $i): void
    {
        $this->authorize('pages.edit');
        $advice = SeoAdvice::latest('id')->firstOrFail();
        $items = $advice->items;
        abort_unless(isset($items[$i]), 404);
        $items[$i]['done'] = ! $items[$i]['done'];
        $advice->update(['items' => $items]);
        if ($items[$i]['done']) {
            ActivityLog::record('seo.advice', "Done from the advice: {$items[$i]['title']}");
        }
    }

    public function render()
    {
        $w = app(CurrentWorkspace::class)->require();
        $state = WriteAdvice::state($w->id);

        return view('livewire.seo.advice', [
            'advice' => SeoAdvice::latest('id')->first(), 'days' => SearchDay::calendar(), 'tz' => $w->timezone,
            'updates' => SearchUpdate::where('begins_at', '>', now()->subMonths(6))->latest('begins_at')->limit(20)->get(),
            'running' => $state === 'running', 'error' => $state === 'running' ? null : $state,
            'blocked' => WriteQueue::blocked(), 'canEdit' => auth()->user()->can('pages.edit'), 'canManage' => auth()->user()->can('workspace.manage'),
        ]);
    }
}
