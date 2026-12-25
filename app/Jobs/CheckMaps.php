<?php

namespace App\Jobs;

use App\Jobs\Concerns\ShowsState;
use App\Models\Workspace;
use App\Search\GoogleException;
use App\Seo\MapCheck;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Measures the company's place in Google Maps for the searches it chose. */
class CheckMaps implements ShouldBeUnique, ShouldQueue
{
    use Queueable, ShowsState;

    private const NAME = 'seo-maps';

    private const MINUTES = 6;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 360;

    public function __construct(public int $workspaceId) {}

    public function handle(MapCheck $check): void
    {
        $this->show(function (Workspace $workspace) use ($check) {
            try {
                $check->measure($workspace);
            } catch (GoogleException $e) {
                return $e->getMessage();
            }

            return null;
        });
    }
}
