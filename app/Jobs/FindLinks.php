<?php

namespace App\Jobs;

use App\Jobs\Concerns\ShowsState;
use App\Models\Workspace;
use App\Seo\LinkSearch;
use App\Seo\SeoException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Looks for websites that link to competitors and not to us. */
class FindLinks implements ShouldBeUnique, ShouldQueue
{
    use Queueable, ShowsState;

    private const NAME = 'seo-links';

    private const MINUTES = 6;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 360;

    public function __construct(public int $workspaceId, public string $tool) {}

    public function handle(LinkSearch $search): void
    {
        $this->show(function (Workspace $workspace) use ($search) {
            try {
                return $search->run($workspace, $this->tool) ? null : 'Nothing new was found.';
            } catch (SeoException $e) {
                return $e->getMessage();
            }
        });
    }
}
