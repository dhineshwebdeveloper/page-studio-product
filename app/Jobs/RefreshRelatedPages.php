<?php

namespace App\Jobs;

use App\Models\Workspace;
use App\Publishing\RelatedPages;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Pages that went online later get links from the older ones. */
class RefreshRelatedPages implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 500;

    public int $uniqueFor = 3600;

    public function __construct(public int $workspaceId) {}

    public function uniqueId(): string
    {
        return (string) $this->workspaceId;
    }

    public function handle(CurrentWorkspace $current): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $current->run($workspace, fn () => RelatedPages::refresh());
        }
    }
}
