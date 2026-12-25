<?php

namespace App\Livewire\Seo;

use App\Models\SearchRow;
use App\Models\ToolKeyword;
use App\Models\TrackedKeyword;
use App\Seo\Searches;
use App\Seo\TrackedKeywords;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The searches: close to the top, lost, won by competitors, and the ones the company follows. */
#[Title('Searches')]
class Keywords extends Component
{
    public const TABS = ['close' => 'Close to the top', 'losing' => 'Losing', 'winning' => 'Winning', 'gaps' => 'Only competitors', 'tracked' => 'Followed'];

    #[Url(except: 'close')]
    public string $tab = 'close';

    public string $add = '';

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $this->tab = isset(self::TABS[$this->tab]) ? $this->tab : 'close';
    }

    public function show(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $this->tab = $tab;
    }

    public function track(?string $term = null): void
    {
        $this->authorize('pages.edit');
        $this->resetErrorBag();
        $terms = collect($term !== null ? [$term] : preg_split('/\R|,/', $this->add))->map(fn ($t) => mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $t))), 0, 200))->filter()->unique();
        if ($terms->isEmpty()) {
            $this->addError('add', 'Type at least one search.');

            return;
        }
        $new = $terms->diff(TrackedKeyword::pluck('term'));
        if (TrackedKeyword::count() + $new->count() > TrackedKeywords::MOST) {
            $this->addError('add', 'You can follow up to '.TrackedKeywords::MOST.' searches.');

            return;
        }
        $new->each(fn ($t) => TrackedKeyword::firstOrCreate(['term' => $t]));
        TrackedKeywords::update();
        $this->reset('add');
        $this->dispatch('notify', message: $new->isEmpty() ? 'You follow this already.' : 'Followed from now on. The place is written down with every check.');
    }

    public function untrack(int $id): void
    {
        $this->authorize('pages.edit');
        TrackedKeyword::findOrFail($id)->delete();
    }

    public function render()
    {
        return view('livewire.seo.keywords', [
            'rows' => match ($this->tab) {
                'close' => Searches::close()->take(100),
                'losing' => Searches::losing(),
                'winning' => Searches::winning(),
                'gaps' => Searches::gaps()->take(100),
                'tracked' => TrackedKeyword::orderByRaw('position is null')->orderBy('position')->orderBy('term')->get(),
            },
            'hasGoogle' => SearchRow::exists(),
            'hasTool' => ToolKeyword::where('own', true)->exists(),
            'canEdit' => auth()->user()->can('pages.edit'),
        ]);
    }
}
