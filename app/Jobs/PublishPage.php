<?php

namespace App\Jobs;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\Site;
use App\Models\Workspace;
use App\Publishing\PublishException;
use App\Publishing\RelatedPages;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Puts one approved page online in the background. */
class PublishPage implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 120;

    public function __construct(public int $workspaceId, public int $pageId) {}

    public function handle(CurrentWorkspace $current): void
    {
        $this->inWorkspace($current, function () {
            $page = Page::with('pageType', 'workspace')->whereKey($this->pageId)->where('status', PageStatus::Publishing)->first();
            if (! $page) {
                return;
            }
            try {
                $site = Site::find($page->site_id) ?? throw new PublishException('This website was removed. Connect one, then publish again.');
                $done = $site->publisher()->publish($page, $page->content);
            } catch (PublishException $e) {
                if ($e->retryable && $this->attempts() < $this->tries) {
                    $page->forceFill(['publish_error' => $e->getMessage()])->save();
                    $this->release([20, 60, 180][$this->attempts() - 1] ?? 180);

                    return;
                }
                $this->giveBack($e->getMessage());

                return;
            }
            Page::whereKey($page->id)->where('status', PageStatus::Publishing)->update([
                'status' => PageStatus::Live,
                'remote_id' => $done['id'],
                // It becomes a link here, so only a real web address is kept.
                'live_url' => preg_match('#^https?://#i', (string) $done['url']) ? $done['url'] : null,
                'live_revision' => $page->revision,
                'related' => RelatedPages::mark($page),
                'published_at' => now(),
                'publish_error' => null,
            ]);
        });
    }

    public function failed(?Throwable $e): void
    {
        $this->inWorkspace(app(CurrentWorkspace::class), fn () => $this->giveBack('Publishing stopped because of an error on our side. Try again.'));
    }

    private function giveBack(string $message): void
    {
        Page::whereKey($this->pageId)->where('status', PageStatus::Publishing)
            ->update(['status' => PageStatus::Approved, 'publish_error' => mb_substr($message, 0, 500)]);
    }

    private function inWorkspace(CurrentWorkspace $current, callable $do): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $current->run($workspace, $do);
        }
    }
}
