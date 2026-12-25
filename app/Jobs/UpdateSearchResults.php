<?php

namespace App\Jobs;

use App\Models\GoogleConnection;
use App\Models\Workspace;
use App\Search\GoogleException;
use App\Search\SearchResults;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class UpdateSearchResults implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 500;

    public int $uniqueFor = 1800;

    public function __construct(public int $workspaceId) {}

    public function uniqueId(): string
    {
        return (string) $this->workspaceId;
    }

    public function handle(CurrentWorkspace $current): void
    {
        if (! $workspace = Workspace::find($this->workspaceId)) {
            return;
        }
        $current->run($workspace, function () {
            $google = GoogleConnection::whereNotNull('property')->whereNotNull('private_key')->first();
            if (! $google) {
                return;
            }
            try {
                SearchResults::update($google);
            } catch (GoogleException $e) {
                $google->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
                if ($e->retryable && $this->attempts() < $this->tries) {
                    $this->release(120);
                }
            }
        });
    }
}
