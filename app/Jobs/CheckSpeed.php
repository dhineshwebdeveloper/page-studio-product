<?php

namespace App\Jobs;

use App\Models\GoogleConnection;
use App\Models\Page;
use App\Models\Workspace;
use App\Search\Google;
use App\Search\GoogleException;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckSpeed implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public int $workspaceId, public int $pageId) {}

    public function handle(CurrentWorkspace $current): void
    {
        if (! $workspace = Workspace::find($this->workspaceId)) {
            return;
        }
        $current->run($workspace, function () {
            $page = Page::whereNotNull('live_url')->find($this->pageId);
            $key = GoogleConnection::first()?->speed_key;
            if (! $page || ! $key) {
                return;
            }
            try {
                $speed = Google::speed($key, $page->live_url);
                $page->forceFill(['speed_score' => $speed['score'], 'speed' => $speed, 'speed_error' => null, 'speed_checked_at' => now()])->save();
            } catch (GoogleException $e) {
                if ($e->retryable && $this->attempts() < $this->tries) {
                    $this->release(60);

                    return;
                }
                $page->forceFill(['speed_error' => mb_substr($e->getMessage(), 0, 500), 'speed_checked_at' => now()])->save();
            }
        });
    }
}
