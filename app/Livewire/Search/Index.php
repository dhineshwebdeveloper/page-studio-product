<?php

namespace App\Livewire\Search;

use App\Jobs\CheckSpeed;
use App\Jobs\UpdateSearchResults;
use App\Models\ActivityLog;
use App\Models\GoogleConnection;
use App\Models\Page;
use App\Search\Google;
use App\Search\GoogleException;
use App\Search\SearchResults;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** How the online pages do in Google, and how fast they are. */
#[Title('Google results')]
class Index extends Component
{
    use WithPagination;

    private const SPEED_AT_ONCE = 10; // each measurement takes Google about half a minute

    #[Url(except: 'impressions')]
    public string $sort = 'impressions';

    /** What people type; never filled from the database. */
    public string $keyFile = '';

    public string $speedKey = '';

    /** Something was started, so look for new numbers. */
    public bool $watch = false;

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function connect(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $file = strlen($this->keyFile) <= 10000 ? json_decode(trim($this->keyFile), true) : null;
        $email = is_array($file) ? ($file['client_email'] ?? null) : null;
        $key = is_array($file) ? ($file['private_key'] ?? null) : null;
        if (! is_string($email) || ! is_string($key) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $this->addError('keyFile', 'Paste everything that is in the JSON key file of the service account.');

            return;
        }
        $google = $this->google();
        if ($this->readProperties($google->fill(['client_email' => $email, 'private_key' => $key]), 'keyFile')) {
            ActivityLog::record('google.connected', 'Connected Google Search Console');
            $this->reset('keyFile');
        }
    }

    /** After the person gave the service account access in Search Console. */
    public function refreshProperties(): void
    {
        $this->authorize('workspace.manage');
        $google = $this->google();
        abort_unless((bool) $google->private_key, 422);
        $this->readProperties($google, 'property');
    }

    public function setProperty(string $property): void
    {
        $this->authorize('workspace.manage');
        $google = $this->google();
        abort_unless(in_array($property, $google->properties ?? [], true), 422);
        if ($google->property !== $property) {
            SearchResults::forget();
        }
        $google->update(['property' => $property]);
        ActivityLog::record('google.property', "Search results are read from $property");
        $this->refreshResults();
    }

    public function refreshResults(): void
    {
        $this->authorize('pages.edit');
        if (! $this->google()->property) {
            return;
        }
        UpdateSearchResults::dispatch(app(CurrentWorkspace::class)->require()->id);
        $this->watch = true;
        $this->dispatch('notify', message: 'Reading your results from Google.');
    }

    public function saveSpeedKey(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $key = trim($this->speedKey);
        try {
            if (! preg_match('/^[\x21-\x7E]{20,200}$/', $key)) {
                throw new GoogleException('Paste the whole key.');
            }
            Google::checkSpeedKey($key);
        } catch (GoogleException $e) {
            $this->addError('speedKey', $e->getMessage());

            return;
        }
        $this->google()->fill(['speed_key' => $key])->save();
        $this->reset('speedKey');
        ActivityLog::record('google.speed_key', 'Saved the PageSpeed key');
        $this->dispatch('notify', message: 'The key works.');
    }

    /** Measure the pages that were measured longest ago, or never. */
    public function checkSpeed(): void
    {
        $this->authorize('pages.edit');
        if (! $this->google()->speed_key) {
            return;
        }
        $ids = $this->online()->whereNotNull('live_url')->orderBy('speed_checked_at')->orderBy('id')->limit(self::SPEED_AT_ONCE)->pluck('id');
        foreach ($ids as $id) {
            CheckSpeed::dispatch(app(CurrentWorkspace::class)->require()->id, $id);
        }
        $this->watch = $ids->isNotEmpty();
        $this->dispatch('notify', message: $ids->isEmpty() ? 'No pages are online yet.' : "Measuring {$ids->count()} ".str('page')->plural($ids->count()).'. This takes a few minutes.');
    }

    public function disconnect(): void
    {
        $this->authorize('workspace.manage');
        $this->google()->delete();
        SearchResults::forget();
        ActivityLog::record('google.disconnected', 'Removed the Google keys');
        $this->dispatch('notify', message: 'The Google keys were removed.');
    }

    private function readProperties(GoogleConnection $google, string $field): bool
    {
        try {
            $properties = Google::properties(Google::token($google->client_email, $google->private_key));
        } catch (GoogleException $e) {
            $this->addError($field, $e->getMessage());

            return false;
        }
        $google->fill(['properties' => $properties, 'last_error' => null]);
        if (! in_array($google->property, $properties, true)) {
            $google->property = null;
        }
        $google->save();
        if (! $properties) {
            $this->addError('property', 'This account has no access to a property yet.');
        } elseif (count($properties) === 1 && ! $google->property) {
            $this->setProperty($properties[0]);
        }

        return true;
    }

    private function google(): GoogleConnection
    {
        return GoogleConnection::firstOrNew();
    }

    private function online(): Builder
    {
        return Page::whereNotNull('live_revision');
    }

    public function render()
    {
        $sort = in_array($this->sort, ['clicks', 'impressions', 'position', 'speed_score'], true) ? $this->sort : 'impressions';
        // Where a low number needs attention, it comes first. Pages without a number come last.
        $pages = $this->online()->orderByRaw("$sort is null")->orderBy($sort, $sort === 'speed_score' || $sort === 'position' ? 'asc' : 'desc')->orderBy('id')->paginate(50);

        return view('livewire.search.index', [
            'google' => $this->google(),
            'pages' => $pages,
            'sums' => $this->online()->toBase()->selectRaw('count(*) as pages, sum(clicks) as clicks, sum(impressions) as impressions')->first(),
            'canManage' => auth()->user()->can('workspace.manage'),
            'canEdit' => auth()->user()->can('pages.edit'),
        ]);
    }
}
