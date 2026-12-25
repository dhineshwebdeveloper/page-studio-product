<?php

namespace App\Livewire\Seo;

use App\Seo\ReportData;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One page for the owner or a client: what was done, and what Google shows. Made to be printed. */
#[Title('SEO report')]
class Summary extends Component
{
    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function render()
    {
        return view('livewire.seo.summary', ReportData::for(app(CurrentWorkspace::class)->require()));
    }
}
