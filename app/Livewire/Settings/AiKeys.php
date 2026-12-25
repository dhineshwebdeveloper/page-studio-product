<?php

namespace App\Livewire\Settings;

use App\Ai\AiException;
use App\Ai\AiProvider;
use App\Livewire\Concerns\LimitsUse;
use App\Models\ActivityLog;
use App\Models\AiConnection;
use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The company's own AI keys. A key is tried before it is saved. */
#[Title('AI keys')]
class AiKeys extends Component
{
    use LimitsUse;

    public string $provider = 'openai';

    /** The key being typed; never filled from the database. */
    public string $key = '';

    // Custom provider only.
    public string $label = '';

    public string $baseUrl = '';

    public string $model = '';

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function updatedProvider(): void
    {
        $this->reset('key', 'label', 'baseUrl', 'model');
        $this->resetErrorBag();
    }

    /** Check the key and save it. A key for a provider that is already there replaces the old one. */
    public function save(): void
    {
        $this->authorize('workspace.manage');
        abort_unless(in_array($this->provider, AiProvider::all(), true), 404);
        if ($this->tooOften('try-key', 15, 600)) {
            return;
        }
        $this->resetErrorBag();
        $custom = $this->provider === 'custom';
        $key = trim($this->key);
        $label = $custom ? trim($this->label) : '';
        $wanted = $custom ? trim($this->model) : '';
        $base = null;

        if ($custom) {
            if ($label === '' || mb_strlen($label) > 60) {
                $this->addError('label', 'Give it a name of up to 60 characters.');
            }
            if (mb_strlen($wanted) > 120) {
                $this->addError('model', 'This model name is too long.');
            }
            try {
                // People often paste the address of the call itself.
                $base = OutsideHttp::clean(preg_replace('#/(chat/completions|models)/?$#', '', trim($this->baseUrl)));
                if (strlen($base) > 255) {
                    throw new UnsafeUrl('This address is too long.');
                }
            } catch (UnsafeUrl $e) {
                $this->addError('baseUrl', $e->getMessage());
            }
        }
        if (! preg_match('/^[\x21-\x7E]*$/', $key) || strlen($key) > 1000 || (! $custom && strlen($key) < 16)) {
            $this->addError('key', 'Paste the whole key.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $client = AiProvider::for($this->provider, $label, $base);
        try {
            $models = $custom ? $this->customModels($client, $key, $wanted) : $client->models($key);
        } catch (AiException $e) {
            $this->addError('key', $e->getMessage());

            return;
        }
        if (! $models) {
            $this->addError($custom ? 'model' : 'key', $custom ? 'This service does not list its models. Type the name of the model.' : 'This key works but may not use any model that writes text.');

            return;
        }

        $connection = AiConnection::firstOrNew(['provider' => $this->provider, 'label' => $label]);
        $isNew = ! $connection->exists;
        $keep = ! $isNew && in_array($connection->model, $models, true) ? $connection->model : $client->firstChoice($models);
        $connection->fill(['base_url' => $base, 'api_key' => $key, 'models' => $models, 'model' => $wanted ?: $keep]);
        if ($isNew) {
            $connection->is_default = ! AiConnection::where('is_default', true)->exists();
        }
        $connection->save();
        $this->reset('key', 'label', 'baseUrl', 'model');
        ActivityLog::record('ai.key_saved', ($isNew ? 'Added' : 'Replaced')." the {$client->name()} key");
        $this->dispatch('notify', message: "{$client->name()} works. Check which model writes your pages.");
    }

    /** A service without a model list is proved to work with one tiny question to the model that was typed. */
    private function customModels(AiProvider $client, string $key, string $wanted): array
    {
        try {
            $models = $client->models($key);
        } catch (AiException $e) {
            if ($wanted === '') {
                throw $e;
            }
            $models = [];
        }
        if ($wanted !== '' && ! in_array($wanted, $models, true)) {
            $client->write($key, $wanted, 'You answer in JSON.', 'Return the JSON object {"ok": true}.');
            array_unshift($models, $wanted);
        }

        return $models;
    }

    public function setModel(int $id, string $model): void
    {
        $this->authorize('workspace.manage');
        $connection = AiConnection::findOrFail($id);
        abort_unless(in_array($model, $connection->models, true), 422);
        $connection->update(['model' => $model]);
        ActivityLog::record('ai.model_changed', "{$connection->client()->name()} now writes with $model");
        $this->dispatch('notify', message: "{$connection->client()->name()} now uses $model.");
    }

    public function makeDefault(int $id): void
    {
        $this->authorize('workspace.manage');
        $connection = AiConnection::findOrFail($id);
        AiConnection::whereKeyNot($connection->id)->update(['is_default' => false]);
        $connection->update(['is_default' => true]);
        ActivityLog::record('ai.default_changed', "Pages are now written with {$connection->client()->name()}");
    }

    public function remove(int $id): void
    {
        $this->authorize('workspace.manage');
        $connection = AiConnection::findOrFail($id);
        $connection->delete();
        AiConnection::active()?->update(['is_default' => true]);
        ActivityLog::record('ai.key_removed', "Removed the {$connection->client()->name()} key");
        $this->dispatch('notify', message: 'The key was removed.');
    }

    public function render()
    {
        return view('livewire.settings.ai-keys', [
            'choices' => collect(AiProvider::all())->mapWithKeys(fn ($p) => [$p => $p === 'custom' ? 'Another service (custom)' : AiProvider::for($p)->name()])->all(),
            'keyUrl' => in_array($this->provider, AiProvider::all(), true) ? AiProvider::for($this->provider)->keyUrl() : '',
            'connections' => AiConnection::orderByDesc('is_default')->orderBy('id')->get(),
            'canManage' => auth()->user()->can('workspace.manage'),
        ]);
    }
}
