<?php

namespace App\Jobs;

use App\Data\DataException;
use App\Data\SheetSync;
use App\Models\DataSource;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The daily sync of one Google Sheet. */
class SyncSheet implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $workspaceId, public int $sourceId) {}

    public function handle(CurrentWorkspace $current): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $current->run($workspace, function () {
                $source = DataSource::with('pageType')->where('kind', 'sheet')->where('auto_sync', true)->find($this->sourceId);
                try {
                    $source && SheetSync::run($source);
                } catch (DataException) {
                    // Shown on the Data screen.
                }
            });
        }
    }
}
