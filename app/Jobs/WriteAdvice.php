<?php

namespace App\Jobs;

use App\Jobs\Concerns\ShowsState;
use App\Models\Workspace;
use App\Seo\Advisor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class WriteAdvice implements ShouldBeUnique, ShouldQueue
{
    use Queueable, ShowsState;

    private const NAME = 'seo-advice';

    private const MINUTES = 6;

    public int $tries = 1;

    public int $timeout = 340;

    public int $uniqueFor = 360;

    public function __construct(public int $workspaceId) {}

    public function handle(Advisor $advisor): void
    {
        $this->show(fn (Workspace $w) => $advisor->write($w));
    }
}
