<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Writing\PageWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Writes one page in the background. Runs as the page's own workspace. */
class WritePage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Longer than three AI calls. The queue's retry_after must stay above this (config/queue.php). */
    public int $timeout = 540;

    public bool $failOnTimeout = true;

    public function __construct(public int $workspaceId, public int $pageId, public ?string $note = null, public ?int $userId = null, public ?string $token = null) {}

    public function handle(CurrentWorkspace $current, PageWriter $writer): void
    {
        $this->inWorkspace($current, function () use ($writer) {
            // "Writing" is accepted too: a worker that was stopped half-way leaves that status behind.
            $claimed = $this->mine()->whereIn('status', [PageStatus::Queued, PageStatus::Writing])->update(['status' => PageStatus::Writing]);
            if (! $claimed) {
                return; // Taken out of the queue or deleted.
            }
            $page = Page::with('pageType')->findOrFail($this->pageId);

            try {
                $writer->write($page, $this->note, $this->userId);
            } catch (AiException $e) {
                if ($e->retryable && $this->attempts() < $this->tries) {
                    $this->mine()->where('status', PageStatus::Writing)->update(['status' => PageStatus::Queued, 'error' => $e->getMessage()]);
                    $this->release([30, 90, 240, 600][$this->attempts() - 1] ?? 600);

                    return;
                }
                $this->markFailed($e->getMessage());
            }
        });
    }

    /** Called when the job crashed or ran out of tries. */
    public function failed(?Throwable $e): void
    {
        $this->inWorkspace(app(CurrentWorkspace::class), fn () => $this->markFailed('Writing stopped because of an error on our side. Try again.'));
    }

    /** The page, unless it was taken out of the queue and sent again: then the newer job writes it. */
    private function mine(): Builder
    {
        return Page::whereKey($this->pageId)->when($this->token, fn ($q) => $q->where('write_token', $this->token));
    }

    private function markFailed(string $message): void
    {
        $this->mine()->whereIn('status', [PageStatus::Queued, PageStatus::Writing])
            ->update(['status' => PageStatus::Failed, 'error' => mb_substr($message, 0, 500)]);
    }

    private function inWorkspace(CurrentWorkspace $current, callable $do): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $current->run($workspace, $do);
        }
    }
}
