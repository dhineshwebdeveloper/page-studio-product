<?php

namespace App\Livewire\Seo;

use App\Billing\Billing;
use App\Jobs\FindLinks;
use App\Models\ActivityLog;
use App\Models\LinkProspect;
use App\Models\SeoConnection;
use App\Seo\SeoTool;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Websites that could link to the company: they already link to a competitor. */
#[Title('Links from other websites')]
class Links extends Component
{
    use WithPagination;

    public const TABS = ['open' => 'To ask', 'asked' => 'Asked', 'won' => 'Links to us', 'dismissed' => 'Not for us'];

    public string $tab = 'open';

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function show(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $this->tab = $tab;
        $this->resetPage();
    }

    public function find(string $tool): void
    {
        $this->authorize('pages.edit');
        abort_unless(isset(SeoTool::ALL[$tool]), 422);
        if ($why = Billing::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        FindLinks::start(app(CurrentWorkspace::class)->require()->id, $tool);
    }

    public function mark(int $id, string $status): void
    {
        $this->authorize('pages.edit');
        abort_unless(isset(self::TABS[$status]), 422);
        $p = LinkProspect::findOrFail($id);
        $p->update(['status' => $status]);
        if ($status === 'won') {
            ActivityLog::record('seo.link_won', "{$p->domain} links to you now");
        }
    }

    public function render()
    {
        $workspace = app(CurrentWorkspace::class)->require();
        $state = FindLinks::state($workspace->id);

        return view('livewire.seo.links', [
            'rows' => LinkProspect::where('status', $this->tab)->orderByRaw('json_length(rivals) desc')->orderByDesc('authority')->orderBy('id')->paginate(30),
            'counts' => LinkProspect::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'tools' => SeoConnection::orderBy('tool')->pluck('tool'), 'rivals' => $workspace->seo['competitors'] ?? [],
            'running' => $state === 'running', 'error' => $state === 'running' ? null : $state, 'canEdit' => auth()->user()->can('pages.edit'),
        ]);
    }
}
