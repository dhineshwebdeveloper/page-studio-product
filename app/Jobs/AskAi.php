<?php

namespace App\Jobs;

use App\Jobs\Concerns\ShowsState;
use App\Models\Workspace;
use App\Seo\AiAnswers;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Asks the AI assistants the questions of customers. "suggest": lets the AI write the questions instead. "advise": writes advice from the answers after it. */
class AskAi implements ShouldBeUnique, ShouldQueue
{
    use Queueable, ShowsState;

    private const NAME = 'seo-ask';

    private const MINUTES = 10;

    public int $tries = 1;

    public int $timeout = 560;

    public int $uniqueFor = 600;

    public function __construct(public int $workspaceId, public string $then = '') {}

    public function handle(AiAnswers $answers): void
    {
        $this->show(fn (Workspace $w) => $this->then === 'suggest' ? $answers->suggest($w) : $answers->ask($w));
        if ($this->then === 'advise') {
            WriteAdvice::start($this->workspaceId);
        }
    }
}
