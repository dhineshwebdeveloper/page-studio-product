<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Activity')]
class ActivityList extends Component
{
    use WithPagination;

    public function render()
    {
        $this->authorize('workspace.view');

        return view('livewire.activity-list', [
            'logs' => ActivityLog::with('user')->latest('id')->paginate(50),
        ]);
    }
}
