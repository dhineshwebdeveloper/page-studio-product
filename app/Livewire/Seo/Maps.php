<?php

namespace App\Livewire\Seo;

use App\Billing\Billing;
use App\Jobs\CheckMaps;
use App\Models\ActivityLog;
use App\Models\GoogleConnection;
use App\Models\MapRank;
use App\Search\GoogleException;
use App\Search\Places;
use App\Seo\MapCheck;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The company in Google Maps. What Google sends is shown and forgotten; only our own places are kept. */
#[Title('Google Maps')]
class Maps extends Component
{
    public string $key = '';

    public string $query = '';

    public string $terms = '';

    public int $km = 5;

    /** Companies Google found, to choose from. @var list<array{id: string, name: string, address: string}> */
    #[Locked]
    public array $found = [];

    /** The profile as read just now. */
    #[Locked]
    public ?array $profile = null;

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $seo = app(CurrentWorkspace::class)->require()->seo ?? [];
        $this->terms = implode("\n", $seo['maps']['terms'] ?? []);
        $this->km = $seo['maps']['km'] ?? 5;
        $this->query = trim(($seo['company']['name'] ?? app(CurrentWorkspace::class)->require()->name).' '.($seo['company']['city'] ?? ''));
    }

    public function saveKey(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $key = trim($this->key);
        try {
            if (! preg_match('/^[\x21-\x7E]{20,200}$/', $key)) {
                throw new GoogleException('Paste the whole key.');
            }
            Places::search($key, 'cafe');
        } catch (GoogleException $e) {
            $this->addError('key', $e->getMessage());

            return;
        }
        (GoogleConnection::first() ?? new GoogleConnection)->fill(['places_key' => $key])->save();
        $this->reset('key');
        ActivityLog::record('google.places_key', 'Saved the Google Maps key');
        $this->dispatch('notify', message: 'The key works.');
    }

    public function removeKey(): void
    {
        $this->authorize('workspace.manage');
        GoogleConnection::first()?->update(['places_key' => null]);
        $this->reset('found', 'profile');
        ActivityLog::record('google.places_key', 'Removed the Google Maps key');
    }

    public function find(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $this->validate(['query' => ['required', 'max:200']], ['query.required' => 'Write the name and city of your company.']);
        try {
            $all = Places::search((string) GoogleConnection::first()?->places_key, $this->query, 'places.id,places.displayName,places.formattedAddress');
        } catch (GoogleException $e) {
            $this->addError('query', $e->getMessage());

            return;
        }
        $this->found = array_map(fn ($p) => ['id' => (string) $p['id'], 'name' => (string) ($p['displayName']['text'] ?? ''), 'address' => (string) ($p['formattedAddress'] ?? '')], array_slice($all, 0, 6));
        if (! $this->found) {
            $this->addError('query', 'Google Maps found nothing. Write the name exactly as in your Business Profile, and the city.');
        }
    }

    public function choose(int $i): void
    {
        $this->authorize('workspace.manage');
        $place = $this->found[$i] ?? abort(422);
        $this->store(['place' => $place['id']]);
        MapRank::query()->delete(); // of another company
        $this->reset('found', 'profile');
        ActivityLog::record('seo.maps', 'Chose the company in Google Maps');
    }

    public function saveTerms(): void
    {
        $this->authorize('pages.edit');
        $this->resetErrorBag();
        $terms = collect(preg_split('/[\r\n,]+/', mb_strtolower($this->terms)))->map(fn ($t) => trim($t))->filter()->unique()->values();
        if ($terms->isEmpty() || $terms->count() > MapCheck::TERMS || $terms->contains(fn ($t) => mb_strlen($t) > 100)) {
            $this->addError('terms', 'One to '.MapCheck::TERMS.' searches, one per line.');

            return;
        }
        abort_unless(in_array($this->km, MapCheck::KM, true), 422);
        $this->store(['terms' => $terms->all(), 'km' => $this->km]);
        $this->measure();
    }

    public function measure(): void
    {
        $this->authorize('pages.edit');
        if ($why = Billing::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        CheckMaps::start(app(CurrentWorkspace::class)->require()->id);
    }

    public function look(MapCheck $check): void
    {
        $this->authorize('pages.edit');
        try {
            $this->profile = $check->profile(app(CurrentWorkspace::class)->require());
        } catch (GoogleException $e) {
            $this->dispatch('notify', message: $e->getMessage());
        }
    }

    private function store(array $more): void
    {
        $w = app(CurrentWorkspace::class)->require();
        $w->forceFill(['seo' => ['maps' => $more + ($w->seo['maps'] ?? [])] + ($w->seo ?? [])])->save();
    }

    public function render()
    {
        $w = app(CurrentWorkspace::class)->require();
        $state = CheckMaps::state($w->id);

        return view('livewire.seo.maps', [
            'hasKey' => filled(GoogleConnection::first()?->places_key), 'place' => $w->seo['maps']['place'] ?? null, 'tz' => $w->timezone,
            'ranks' => MapRank::newest($w->seo['maps']['terms'] ?? []),
            'running' => $state === 'running', 'error' => $state === 'running' ? null : $state,
            'canEdit' => auth()->user()->can('pages.edit'), 'canManage' => auth()->user()->can('workspace.manage'),
        ]);
    }
}
