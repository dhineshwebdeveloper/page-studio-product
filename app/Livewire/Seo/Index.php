<?php

namespace App\Livewire\Seo;

use App\Billing\Billing;
use App\Livewire\Concerns\LimitsUse;
use App\Models\ActivityLog;
use App\Models\SeoConnection;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Publishing\PublishException;
use App\Seo\Fixer;
use App\Seo\Report;
use App\Seo\SeoException;
use App\Seo\SeoWork;
use App\Support\CurrentWorkspace;
use App\Writing\WriteQueue;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The SEO work: check the website, let the AI write fixes, approve them, see them proven. */
#[Title('SEO')]
class Index extends Component
{
    use LimitsUse, WithPagination;

    public const TABS = [
        'approve' => ['To approve', ['proposed', 'applying']],
        'open' => ['Problems', ['open', 'preparing']],
        'done' => ['Fixed', ['checking', 'watching', 'fixed']],
        'ignored' => ['Left alone', ['ignored']],
    ];

    #[Url(except: '')]
    public string $tab = '';

    /** What the person sees now: issue id => mark of its proposal. @var array<int, string> */
    #[Locked]
    public array $seen = [];

    public function mount(): void
    {
        $this->authorize('workspace.view');
        if (! isset(self::TABS[$this->tab])) {
            $this->tab = SeoIssue::where('status', 'proposed')->exists() ? 'approve' : 'open';
        }
    }

    public function show(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $this->tab = $tab;
        $this->resetPage();
    }

    public function check(): void
    {
        $this->authorize('pages.edit');
        if ($this->tooOften('read-site', 10, 86400)) {
            return;
        }
        $this->dispatch('notify', message: SeoWork::start() ? 'Reading your website. This takes a few minutes.' : 'A check is already running.');
    }

    public function prepare(int $id): void
    {
        $this->authorize('pages.edit');
        $issue = SeoIssue::findOrFail($id);
        if ($why = SeoWork::blocked($issue)) {
            $this->dispatch('notify', message: $why);

            return;
        }
        SeoWork::prepare($issue);
    }

    public function prepareAll(): void
    {
        $this->authorize('pages.edit');
        $count = SeoWork::prepareAll();
        $this->dispatch('notify', message: $count ? "Preparing $count ".str('fix')->plural($count).'.' : (WriteQueue::blocked() ?? 'There is nothing we can fix from here.'));
    }

    public function approve(int $id): void
    {
        $this->authorize('pages.publish');
        if ($why = Billing::blocked()) {
            $this->dispatch('notify', message: $why);
        } elseif (! SeoWork::approve(SeoIssue::findOrFail($id), auth()->id(), $this->seen[$id] ?? '')) {
            $this->dispatch('notify', message: 'This fix changed in the meantime. Look at it again.');
        }
    }

    /** Everything on this screen, as it was shown. */
    public function approveShown(): void
    {
        $this->authorize('pages.publish');
        if ($why = Billing::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        $count = 0;
        foreach (SeoIssue::whereKey(array_keys($this->seen))->where('status', 'proposed')->get() as $issue) {
            $count += (int) SeoWork::approve($issue, auth()->id(), $this->seen[$issue->id]);
        }
        $this->dispatch('notify', message: "$count ".str('fix')->plural($count).' approved. They go online now and are checked on the live pages.');
    }

    public function ignore(int $id): void
    {
        $this->authorize('pages.edit');
        $issue = SeoIssue::findOrFail($id);
        if ($issue->claim(['open', 'proposed'], 'ignored')) {
            ActivityLog::record('seo.ignored', "Left alone: {$issue->heading()} of {$issue->path()}");
        }
    }

    public function reopen(int $id): void
    {
        $this->authorize('pages.edit');
        SeoIssue::findOrFail($id)->claim('ignored', 'open', ['proposal' => null]);
    }

    public function undo(int $id, Fixer $fixer): void
    {
        $this->authorize('pages.publish');
        $issue = SeoIssue::whereIn('status', ['fixed', 'watching', 'proposed'])->findOrFail($id);
        try {
            $fixer->undo($issue);
        } catch (SeoException|PublishException $e) {
            $this->dispatch('notify', message: 'Not put back: '.$e->getMessage());

            return;
        }
        $issue->update(['status' => 'ignored', 'result' => null, 'proposal' => null]);
        ActivityLog::record('seo.undone', "Put the old state back: {$issue->heading()} of {$issue->path()}");
        $this->dispatch('notify', message: 'The old state is back.');
    }

    /** The open problems as a file for Excel. */
    public function download()
    {
        $this->authorize('workspace.view');
        $rows = SeoIssue::whereNotIn('status', ['closed'])->orderByRaw("field(level, 'error', 'warning', 'notice')")->orderBy('url')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Page', 'Kind', 'Level', 'Problem', 'Status', 'What to do'], escape: '');
            foreach ($rows as $i) {
                // A cell that begins with one of these would run as a formula in Excel.
                fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'$v" : $v,
                    [$i->url, $i->heading(), $i->level, implode(' ', array_column($i->problems, 'text')), $i->status, $i->advice()]), escape: '');
            }
            fclose($out);
        }, 'seo-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $counts = SeoIssue::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $issues = SeoIssue::with('page', 'approver')->whereIn('status', self::TABS[$this->tab][1])
            ->orderByRaw($this->tab === 'done' ? 'coalesce(verified_at, updated_at) desc' : "field(level, 'error', 'warning', 'notice')")->orderBy('id')->paginate(20);
        $this->seen = $issues->getCollection()->where('status', 'proposed')->mapWithKeys(fn ($i) => [$i->id => SeoWork::mark($i)])->all();

        return view('livewire.seo.index', [
            'website' => Report::website(app(CurrentWorkspace::class)->require()),
            'latest' => SeoReport::latest('id')->first(),
            'last' => SeoReport::where('status', 'done')->latest('id')->first(),
            'issues' => $issues,
            'fixable' => $issues->getCollection()->filter(fn ($i) => Fixer::canFix($i))->pluck('id')->flip(),
            'tabCounts' => array_map(fn ($t) => $counts->only($t[1])->sum(), self::TABS),
            'preparing' => (int) $counts->get('preparing'),
            'stuck' => SeoIssue::where('status', 'open')->whereNotNull('error')->count(),
            'busy' => $counts->only(SeoIssue::BUSY)->sum() > 0,
            'blocked' => WriteQueue::blocked(),
            'hasTools' => SeoConnection::exists(),
            'canEdit' => auth()->user()->can('pages.edit'),
            'canApprove' => auth()->user()->can('pages.publish'),
            'tz' => app(CurrentWorkspace::class)->require()->timezone,
        ]);
    }
}
