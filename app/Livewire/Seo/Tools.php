<?php

namespace App\Livewire\Seo;

use App\Livewire\Concerns\LimitsUse;
use App\Mail\SeoReportMail;
use App\Models\ActivityLog;
use App\Models\SeoConnection;
use App\Models\ToolKeyword;
use App\Seo\Company;
use App\Seo\Report;
use App\Seo\SeoException;
use App\Seo\SeoTool;
use App\Support\CurrentWorkspace;
use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Which website is checked, how often, and the keys of Semrush and Ahrefs. */
#[Title('SEO settings')]
class Tools extends Component
{
    use LimitsUse;

    public const COUNTRIES = ['us' => 'United States', 'gb' => 'United Kingdom', 'in' => 'India', 'au' => 'Australia', 'ca' => 'Canada', 'ie' => 'Ireland', 'nz' => 'New Zealand', 'sg' => 'Singapore', 'ae' => 'United Arab Emirates', 'za' => 'South Africa',
        'de' => 'Germany', 'fr' => 'France', 'es' => 'Spain', 'it' => 'Italy', 'nl' => 'Netherlands', 'br' => 'Brazil', 'mx' => 'Mexico'];

    public string $url = '';

    public bool $weekly = false;

    public bool $related = false;

    public string $relatedTitle = '';

    public string $competitors = '';

    /** Who gets the monthly report. */
    public string $readers = '';

    /** @var array<string, string> */
    public array $company = [];

    public string $tool = 'semrush';

    public string $key = '';

    public string $country = 'us';

    public bool $withAudit = false;

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $workspace = app(CurrentWorkspace::class)->require();
        $this->url = (string) Report::website($workspace);
        $this->weekly = (bool) ($workspace->seo['weekly'] ?? false);
        $this->related = filled($workspace->seo['related'] ?? null);
        $this->relatedTitle = $workspace->seo['related'] ?? 'Related pages';
        $this->competitors = implode(', ', $workspace->seo['competitors'] ?? []);
        $this->readers = implode(', ', $workspace->seo['report_to'] ?? []);
        $company = $workspace->seo['company'] ?? [];
        foreach (Company::FIELDS as $f) {
            $this->company[$f] = $f === 'profiles' ? implode("\n", $company[$f] ?? []) : (string) ($company[$f] ?? '');
        }
        $this->company['type'] = $this->company['type'] ?: 'Organization';
    }

    public function saveWebsite(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        try {
            $url = OutsideHttp::clean($this->url);
            if (strlen($url) > 255) {
                throw new UnsafeUrl('This address is too long.');
            }
        } catch (UnsafeUrl $e) {
            $this->addError('url', $e->getMessage());

            return;
        }
        if ($this->related && trim($this->relatedTitle) === '') {
            $this->addError('relatedTitle', 'Write what readers see above the links.');

            return;
        }
        $rivals = collect(preg_split('/[\s,]+/', mb_strtolower($this->competitors), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($d) => preg_replace('#^(https?://)?(www\.)?|/.*$#', '', $d))->unique()->values();
        if ($rivals->count() > 3 || $rivals->contains(fn ($d) => ! preg_match('/^([a-z0-9-]+\.)+[a-z0-9-]{2,}$/', $d) || strlen($d) > 200)) {
            $this->addError('competitors', $rivals->count() > 3 ? 'Up to three competitors.' : 'Write addresses such as example.com, with commas between them.');

            return;
        }
        $this->store(['url' => $url, 'weekly' => $this->weekly, 'related' => $this->related ? mb_substr(trim($this->relatedTitle), 0, 80) : null, 'competitors' => $rivals->all()]);
        ToolKeyword::where('own', false)->whereNotIn('domain', $rivals->all())->delete();
        ActivityLog::record('seo.settings', "The SEO check reads $url".($this->weekly ? ' every week' : ''));
        $this->dispatch('notify', message: 'Saved.');
    }

    public function saveReaders(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $to = collect(preg_split('/[\s,;]+/', mb_strtolower($this->readers), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
        if ($to->count() > 5 || $to->contains(fn ($e) => strlen($e) > 200 || ! filter_var($e, FILTER_VALIDATE_EMAIL))) {
            $this->addError('readers', $to->count() > 5 ? 'Up to five addresses.' : 'Write email addresses, with commas between them.');

            return;
        }
        $this->store(['report_to' => $to->all()]);
        ActivityLog::record('seo.report_readers', $to->isEmpty() ? 'Stopped the monthly SEO report' : 'The monthly SEO report goes to '.$to->implode(', '));
        $this->dispatch('notify', message: $to->isEmpty() ? 'No monthly report is sent.' : 'Saved. The next report goes out on the first of the month.');
    }

    /** The report as it would go out now, to the person who asks. */
    public function sendTest(): void
    {
        $this->authorize('workspace.manage');
        $user = auth()->user();
        $done = RateLimiter::attempt("report-test-{$user->id}", 3, function () use ($user) {
            $mail = SeoReportMail::for(app(CurrentWorkspace::class)->require(), $user->email);
            if ($mail) {
                Mail::to($user->email)->queue($mail);
            }
            $this->dispatch('notify', message: $mail ? "Sent to {$user->email}." : 'Check your website first, then there is something to report.');

            return true;
        }, 3600);
        if (! $done) {
            $this->dispatch('notify', message: 'That was sent three times already. Try again in an hour.');
        }
    }

    public function saveCompany(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        $c = array_map(fn ($v) => trim((string) $v), array_intersect_key($this->company, array_flip(Company::FIELDS)));
        $c['country'] = mb_strtoupper($c['country'] ?? '');
        $c['profiles'] = preg_split('/\s+/', $c['profiles'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        validator(['company' => $c], [
            'company.type' => [Rule::in(array_keys(Company::TYPES))], 'company.name' => ['required', 'max:150'], 'company.phone' => ['nullable', 'regex:/^[+0-9 ()\/.-]{5,40}$/'],
            'company.street' => ['nullable', 'max:150'], 'company.postcode' => ['nullable', 'max:20'], 'company.city' => ['nullable', 'max:100'], 'company.country' => ['nullable', 'regex:/^[A-Z]{2}$/'],
        ], ['company.name.required' => 'Write the name of your company.', 'company.country.regex' => 'Two letters, for example GB or IN.', 'company.phone.regex' => 'Write a phone number.'])->validate();
        if (count($c['profiles']) > 10 || array_filter($c['profiles'], fn ($u) => ! preg_match('#^https://[^\s"<>]{4,300}$#', $u))) {
            $this->addError('company.profiles', 'Up to ten full addresses that start with https://.');

            return;
        }
        $this->store(['company' => array_filter($c)]);
        ActivityLog::record('seo.company', 'Changed the company details for search engines');
        $this->dispatch('notify', message: 'Saved.');
    }

    private function store(array $more): void
    {
        $workspace = app(CurrentWorkspace::class)->require();
        $workspace->forceFill(['seo' => array_filter($more + ($workspace->seo ?? []), fn ($v) => $v !== null && $v !== [])])->save();
    }

    public function connect(): void
    {
        $this->authorize('workspace.manage');
        $this->resetErrorBag();
        if ($this->tooOften('try-key', 15, 600)) {
            return;
        }
        $this->validate(['tool' => [Rule::in(array_keys(SeoTool::ALL))], 'country' => [Rule::in(array_keys(self::COUNTRIES))]]);
        $key = trim($this->key);
        if (! preg_match('/^[\x21-\x7E]{8,500}$/', $key)) {
            $this->addError('key', 'Paste the whole key.');

            return;
        }
        $c = SeoConnection::firstOrNew(['tool' => $this->tool])->fill(['api_key' => $key, 'country' => $this->country, 'with_audit' => $this->withAudit, 'last_error' => null]);
        try {
            $c->client()->check();
        } catch (SeoException $e) {
            $this->addError('key', $e->getMessage());

            return;
        }
        $c->save();
        $this->reset('key');
        ActivityLog::record('seo.connected', 'Connected '.SeoTool::NAMES[$this->tool]);
        $this->dispatch('notify', message: SeoTool::NAMES[$this->tool].' is connected. Its numbers come with the next check.');
    }

    public function remove(string $tool): void
    {
        $this->authorize('workspace.manage');
        SeoConnection::where('tool', $tool)->firstOrFail()->delete();
        ActivityLog::record('seo.disconnected', 'Removed the key of '.SeoTool::NAMES[$tool]);
    }

    public function render()
    {
        return view('livewire.seo.tools', ['connections' => SeoConnection::orderBy('tool')->get(), 'canManage' => auth()->user()->can('workspace.manage')]);
    }
}
