<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Models\ActivityLog;
use App\Models\SeoIssue;
use App\Models\Workspace;
use App\Publishing\PublishException;
use App\Seo\Fixer;
use App\Seo\Kinds;
use App\Seo\SeoException;
use App\Support\CurrentWorkspace;
use App\Writing\PageWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One step of one fix: "prepare" (the AI writes it), "apply" (approved: put it online) or "verify" (look at the live page). */
class SeoFixJob implements ShouldQueue
{
    use Queueable;

    private const STATUS = ['prepare' => 'preparing', 'apply' => 'applying', 'verify' => 'checking'];

    /** Where the issue goes back to when a step fails. */
    private const BACK = ['prepare' => 'open', 'apply' => 'proposed', 'verify' => 'proposed'];

    /** Caches and slow publishing get about a quarter of an hour. */
    private const WAITS = [15, 30, 60, 120, 240, 480];

    public int $tries = 7;

    public int $timeout = 540;

    public bool $failOnTimeout = true;

    public function __construct(public int $workspaceId, public int $issueId, public string $step) {}

    public function handle(CurrentWorkspace $current, Fixer $fixer, PageWriter $writer): void
    {
        $this->inWorkspace($current, function () use ($fixer, $writer) {
            $issue = SeoIssue::where('status', self::STATUS[$this->step])->find($this->issueId);
            if (! $issue) {
                return;
            }
            try {
                match ($this->step) {
                    'prepare' => $issue->update(['proposal' => $fixer->propose($issue, $writer), 'status' => 'proposed']),
                    'apply' => $this->apply($fixer, $issue),
                    'verify' => $this->verify($fixer, $issue),
                };
            } catch (AiException|PublishException|SeoException $e) {
                if ($e->retryable && $this->attempts() < 4) {
                    $issue->update(['error' => $e->getMessage()]);
                    $this->release([30, 90, 240][$this->attempts() - 1] ?? 240);

                    return;
                }
                $this->back($e->getMessage());
            }
        });
    }

    private function apply(Fixer $fixer, SeoIssue $issue): void
    {
        $fixer->apply($issue);
        $issue->update(['status' => 'checking']);
        self::dispatch($this->workspaceId, $this->issueId, 'verify')->delay(config('queue.default') === 'sync' ? null : 10);
    }

    private function verify(Fixer $fixer, SeoIssue $issue): void
    {
        $wrong = $fixer->stillWrong($issue);
        if ($wrong !== null) {
            if ($this->attempts() < $this->tries) {
                $issue->update(['error' => $wrong]);
                $this->release(self::WAITS[$this->attempts() - 1] ?? 480);
            } else {
                $this->back("The change was sent, but the live page does not show it. $wrong A cache on the website can hold it back.");
            }

            return;
        }
        // A ranking needs weeks to move. The change is proven; the numbers are followed in the next reports.
        $ranking = (bool) array_intersect(array_column($issue->problems, 'code'), Kinds::RANKING);
        $issue->update(['status' => $ranking ? 'watching' : 'fixed', 'verified_at' => now(), 'error' => null]);
        ActivityLog::record('seo.verified', "Checked on the live page: {$issue->heading()} of {$issue->path()}", ['issue' => $issue->id]);
    }

    public function failed(?Throwable $e): void
    {
        $this->inWorkspace(app(CurrentWorkspace::class), fn () => $this->back('This stopped because of an error on our side. Try again.'));
    }

    private function back(string $message): void
    {
        SeoIssue::whereKey($this->issueId)->where('status', self::STATUS[$this->step])->update(['status' => self::BACK[$this->step], 'error' => mb_substr($message, 0, 500)]);
    }

    private function inWorkspace(CurrentWorkspace $current, callable $do): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $current->run($workspace, $do);
        }
    }
}
