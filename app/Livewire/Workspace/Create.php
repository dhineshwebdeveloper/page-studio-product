<?php

namespace App\Livewire\Workspace;

use App\Models\ActivityLog;
use App\Models\Workspace;
use DateTimeZone;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('New workspace')]
#[Layout('components.layouts.plain')]
class Create extends Component
{
    public string $name = '';

    public string $timezone = 'UTC';

    public function create()
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
        ]);

        $user = auth()->user();
        $workspace = Workspace::createFor($user, trim($data['name']), $data['timezone']);
        ActivityLog::record('workspace.created', "Created the workspace {$workspace->name}", [], $workspace, $user);

        return $this->redirectRoute('dashboard');
    }

    public function render()
    {
        return view('livewire.workspace.create', [
            'timezones' => DateTimeZone::listIdentifiers(),
            'hasWorkspaces' => auth()->user()->workspaces()->exists(),
        ]);
    }
}
