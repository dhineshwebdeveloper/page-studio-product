<?php

namespace App\Livewire\Sites;

use App\Billing\Billing;
use App\Enums\PageStatus;
use App\Livewire\Concerns\LimitsUse;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\Site;
use App\Publishing\Publisher;
use App\Publishing\PublishException;
use App\Publishing\Shopify;
use App\Publishing\Webflow;
use App\Support\CurrentWorkspace;
use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The websites approved pages go to. A connection is tried before it is saved. */
#[Title('Websites')]
class Index extends Component
{
    use LimitsUse;

    public string $kind = 'wordpress';

    public string $url = '';

    public string $username = '';

    public string $password = '';

    /** Webflow: the collections the token can reach, and the chosen one. */
    #[Locked]
    public array $collections = [];

    public string $collection = '';

    /** A new webhook's signing secret, shown this one time. */
    public string $newSecret = '';

    public int|string $perDay = 0;

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $this->perDay = (int) (app(CurrentWorkspace::class)->require()->seo['per_day'] ?? 0);
    }

    public function updatedKind(): void
    {
        $this->reset('url', 'username', 'password', 'newSecret', 'collections', 'collection');
        $this->resetErrorBag();
    }

    /** How many approved pages go online by themselves each day; 0 = only when someone presses Publish. */
    public function savePerDay(): void
    {
        $this->authorize('pages.publish');
        $this->validate(['perDay' => ['required', 'integer', 'min:0', 'max:200']], ['perDay.*' => 'Write a number from 0 to 200.']);
        $workspace = app(CurrentWorkspace::class)->require();
        $seo = $workspace->seo ?? [];
        unset($seo['per_day']);
        $workspace->forceFill(['seo' => $seo + ($this->perDay ? ['per_day' => $this->perDay] : [])])->save();
        ActivityLog::record('sites.per_day', $this->perDay ? "Approved pages go online by themselves, {$this->perDay} a day" : 'Approved pages go online only by hand');
        $this->dispatch('notify', message: $this->perDay ? "Saved. Each morning up to {$this->perDay} approved ".str('page')->plural($this->perDay).' go online.' : 'Saved. Pages go online only when you press Publish.');
    }

    /** Connecting an address that is already there replaces its sign-in. */
    public function connect(): void
    {
        $this->authorize('workspace.manage');
        abort_unless(isset(Publisher::KINDS[$this->kind]), 404);
        if ($this->tooOften('try-site', 15, 600)) {
            return;
        }
        $this->resetErrorBag();
        $this->newSecret = '';
        if (! $site = $this->typedSite()) {
            return;
        }
        $isNew = ! $site->exists;
        if ($isNew && Billing::sitesFull()) {
            $this->addError('url', 'Your plan has no room for another website. Disconnect one, or take a larger plan.');

            return;
        }
        try {
            $site->publisher()->check();
        } catch (PublishException $e) {
            $this->addError('url', $e->getMessage());

            return;
        }
        if ($isNew) {
            $site->is_default = ! Site::where('is_default', true)->exists();
        }
        $site->forceFill(['checked_at' => now(), 'last_error' => null])->save();
        ActivityLog::record('site.connected', ($isNew ? 'Connected ' : 'Connected again: ').$site->name);
        $this->reset('url', 'username', 'password', 'collections', 'collection');
        $this->newSecret = $this->kind === 'webhook' ? $site->secret : '';
        $this->dispatch('notify', message: "{$site->name} is connected.");
    }

    /** The site as typed in the form, not saved yet; null when something is missing. */
    private function typedSite(): ?Site
    {
        $needs = ['wordpress' => ['url', 'username', 'password'], 'webflow' => ['password'], 'shopify' => ['url', 'password'], 'webhook' => ['url']][$this->kind];
        $this->validate(array_fill_keys($needs, ['required', 'max:255']), ['required' => 'This is needed.']);
        $secret = $this->kind === 'webhook' ? Str::random(48) : trim($this->password);
        $settings = null;

        if ($this->kind === 'webflow') {
            $token = new Site(['name' => 'Webflow', 'kind' => 'webflow', 'url' => '', 'secret' => $secret]);
            try {
                $this->collections = (new Webflow($token))->collections();
            } catch (PublishException $e) {
                $this->addError('password', $e->getMessage());

                return null;
            }
            if (! isset($this->collections[$this->collection])) {
                $this->collection = '';
                $this->addError('collection', $this->collections ? 'Choose where the pages go, then connect.' : 'This token reaches no CMS collection. Make one in Webflow first.');

                return null;
            }
            $settings = ['collection' => $this->collection];
            $old = Site::where('kind', 'webflow')->get()->first(fn ($s) => ($s->settings['collection'] ?? '') === $this->collection);
            $url = $old->url ?? '';
        } elseif ($this->kind === 'shopify') {
            $url = Shopify::store($this->url);
            if (! $url || (! str_starts_with($secret, 'shpat_') && trim($this->username) === '')) {
                $this->addError($url ? 'username' : 'url', $url ? 'This is needed.' : 'Use the address that ends in .myshopify.com.');

                return null;
            }
        } else {
            try {
                $url = OutsideHttp::clean($this->kind === 'wordpress' ? preg_replace('#/wp-(admin|login\.php|json).*$#', '', trim($this->url)) : $this->url);
            } catch (UnsafeUrl $e) {
                $this->addError('url', $e->getMessage());

                return null;
            }
        }

        $site = $old ?? Site::where('kind', $this->kind)->where('url', $url)->first() ?? new Site(['kind' => $this->kind, 'url' => $url]);

        return $site->fill([
            'name' => $url ? parse_url($url, PHP_URL_HOST) : 'Webflow',
            'username' => in_array($this->kind, ['wordpress', 'shopify'], true) ? trim($this->username) : null,
            'secret' => $secret,
        ] + ($settings ? ['settings' => $settings] : []));
    }

    public function check(int $id): void
    {
        $this->authorize('workspace.manage');
        $site = Site::findOrFail($id);
        try {
            $site->publisher()->check();
            $site->forceFill(['checked_at' => now(), 'last_error' => null])->save();
            $this->dispatch('notify', message: "{$site->name} works.");
        } catch (PublishException $e) {
            $site->forceFill(['checked_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }

    public function makeDefault(int $id): void
    {
        $this->authorize('workspace.manage');
        $site = Site::findOrFail($id);
        Site::whereKeyNot($site->id)->update(['is_default' => false]);
        $site->update(['is_default' => true]);
        ActivityLog::record('site.default_changed', "New pages now go to {$site->name}");
    }

    public function remove(int $id): void
    {
        $this->authorize('workspace.manage');
        $site = Site::findOrFail($id);
        if (Page::where('site_id', $site->id)->where('status', PageStatus::Publishing)->exists()) {
            $this->dispatch('notify', message: 'Pages are being published there now. Try again in a minute.');

            return;
        }
        $site->delete();
        Site::main()?->update(['is_default' => true]);
        ActivityLog::record('site.removed', "Disconnected {$site->name}");
        $this->dispatch('notify', message: "{$site->name} was disconnected. Its pages stay online.");
    }

    public function render()
    {
        return view('livewire.sites.index', [
            'sites' => Site::withCount(['pages as online_count' => fn ($q) => $q->whereNotNull('live_revision')])->orderByDesc('is_default')->orderBy('id')->get(),
            'canManage' => auth()->user()->can('workspace.manage'),
            'canPublish' => auth()->user()->can('pages.publish'),
            'exportable' => Page::whereIn('status', [PageStatus::Approved, PageStatus::Publishing, PageStatus::Live])->count(),
        ]);
    }
}
