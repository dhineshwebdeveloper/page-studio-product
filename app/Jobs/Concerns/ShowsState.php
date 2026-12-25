<?php

namespace App\Jobs\Concerns;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** For a job a person starts and waits for: one at a time per company, and the screen can say what it does. Needs $workspaceId, NAME and MINUTES. */
trait ShowsState
{
    public function uniqueId(): string
    {
        return (string) $this->workspaceId;
    }

    /** "running", or what went wrong last time. */
    public static function state(int $workspace): ?string
    {
        return Cache::get(self::NAME."-$workspace");
    }

    public static function start(int $workspace, mixed ...$more): void
    {
        Cache::put(self::NAME."-$workspace", 'running', self::MINUTES * 60);
        self::dispatch($workspace, ...$more);
    }

    /** @param  callable(Workspace): ?string  $do  returns what went wrong */
    protected function show(callable $do): void
    {
        if ($workspace = Workspace::find($this->workspaceId)) {
            $error = app(CurrentWorkspace::class)->run($workspace, fn () => $do($workspace));
            $error ? Cache::put(self::NAME."-{$workspace->id}", $error, 86400) : Cache::forget(self::NAME."-{$workspace->id}");
        }
    }

    public function failed(?Throwable $e): void
    {
        Cache::put(self::NAME."-{$this->workspaceId}", 'This stopped because of an error on our side. Try again.', 86400);
    }
}
