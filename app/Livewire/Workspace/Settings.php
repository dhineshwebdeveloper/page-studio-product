<?php

namespace App\Livewire\Workspace;

use App\Billing\Billing;
use App\Billing\BillingException;
use App\Models\ActivityLog;
use App\Models\AiConnection;
use App\Models\GoogleConnection;
use App\Models\SeoConnection;
use App\Models\Site;
use App\Models\User;
use App\Support\CurrentWorkspace;
use DateTimeZone;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Workspace settings')]
class Settings extends Component
{
    public string $name = '';

    public string $timezone = 'UTC';

    public string $confirmName = '';

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $workspace = app(CurrentWorkspace::class)->require();
        $this->name = $workspace->name;
        $this->timezone = $workspace->timezone;
    }

    public function save(): void
    {
        $this->authorize('workspace.manage');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
        ]);

        $workspace = app(CurrentWorkspace::class)->require();
        $workspace->update($data);
        ActivityLog::record('workspace.updated', 'Updated the workspace settings', $workspace->getChanges() ? array_intersect_key($workspace->getChanges(), $data) : []);
        $this->dispatch('notify', message: 'Settings saved.');
    }

    public function deleteWorkspace()
    {
        $this->authorize('workspace.delete');
        $workspace = app(CurrentWorkspace::class)->require();
        $this->validate(['confirmName' => ['required', Rule::in([$workspace->name])]], ['confirmName.in' => 'Type the workspace name exactly to delete it.']);

        // Stop the payments first. If that fails the workspace stays, so nobody pays for something that is gone.
        $sub = Billing::subscription();
        if ($sub?->is_good) {
            try {
                $sub->gatewayClient()->cancel($sub, true);
            } catch (BillingException $e) {
                $this->addError('confirmName', 'The plan could not be cancelled, so nothing was deleted. '.$e->getMessage());

                return null;
            }
        }

        if ($sub && ! $sub->is_good) {
            try {
                $sub->gatewayClient()->cancel($sub, true); // An unpaid one must not start later.
            } catch (BillingException) {
                // It was over already.
            }
        }

        // Keys and sign-ins go now; the rest follows after some days (routes/console.php).
        foreach ([AiConnection::class, Site::class, GoogleConnection::class, SeoConnection::class] as $secrets) {
            $secrets::query()->delete();
        }
        ActivityLog::record('workspace.deleted', "Deleted the workspace {$workspace->name}");
        User::where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);
        $workspace->members()->detach();
        $workspace->delete();

        return $this->redirectRoute('dashboard');
    }

    public function createdAt(): string
    {
        $ws = app(CurrentWorkspace::class)->require()->loadMissing('owner');

        return $ws->created_at->timezone($ws->timezone)->format('j M Y').' by '.($ws->owner?->name ?? 'the owner');
    }

    public function render()
    {
        return view('livewire.workspace.settings', [
            'timezones' => DateTimeZone::listIdentifiers(),
            'canManage' => auth()->user()->can('workspace.manage'),
            'canDelete' => auth()->user()->can('workspace.delete'),
        ]);
    }
}
