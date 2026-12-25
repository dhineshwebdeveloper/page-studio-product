<?php

namespace App\Seo;

use App\Billing\Billing;
use App\Jobs\RunSeoReport;
use App\Jobs\SeoFixJob;
use App\Models\ActivityLog;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Support\CurrentWorkspace;
use App\Writing\WriteQueue;

/** Starts the background steps of the SEO work for the current company. */
class SeoWork
{
    private const AT_ONCE = 25; // fixes the AI prepares in one go, so a big website does not empty an AI account

    public static function start(bool $weekly = false): ?SeoReport
    {
        $workspace = app(CurrentWorkspace::class)->require();
        $url = Report::website($workspace);
        // A worker that was stopped half-way leaves "running" behind.
        if (! $url || SeoReport::where('status', 'running')->where('created_at', '>', now()->subMinutes(20))->exists()) {
            return null;
        }
        SeoReport::where('status', 'running')->update(['status' => 'failed', 'error' => 'The check was interrupted.', 'finished_at' => now()]);
        $report = SeoReport::create(['url' => $url]);
        RunSeoReport::dispatch($workspace->id, $report->id, $weekly);

        return $report;
    }

    public static function prepare(SeoIssue $issue): bool
    {
        if (self::blocked($issue) || ! Fixer::canFix($issue) || ! $issue->claim(['open', 'proposed'], 'preparing')) {
            return false;
        }
        SeoFixJob::dispatch($issue->workspace_id, $issue->id, 'prepare');

        return true;
    }

    public static function blocked(SeoIssue $issue): ?string
    {
        return in_array($issue->kind, Kinds::WITH_AI, true) ? WriteQueue::blocked() : Billing::blocked();
    }

    public static function prepareAll(): int
    {
        $count = 0;
        foreach (SeoIssue::where('status', 'open')->whereIn('kind', Kinds::FIXABLE)->orderByRaw('error is not null')->orderByRaw("field(level, 'error', 'warning', 'notice')")->orderBy('id')->lazy() as $issue) {
            if ($count >= self::AT_ONCE) {
                break;
            }
            $count += (int) self::prepare($issue);
        }

        return $count;
    }

    /** $seen: the proposal as the person saw it, so nothing else is approved by accident. */
    public static function approve(SeoIssue $issue, int $userId, string $seen): bool
    {
        if ($issue->status !== 'proposed' || ! $issue->proposal || self::mark($issue) !== $seen
            || ! $issue->claim('proposed', 'applying', ['approved_by' => $userId, 'approved_at' => now()])) {
            return false;
        }
        ActivityLog::record('seo.approved', "Approved a fix: {$issue->heading()} of {$issue->path()}", ['issue' => $issue->id, 'proposal' => $issue->proposal]);
        SeoFixJob::dispatch($issue->workspace_id, $issue->id, 'apply');

        return true;
    }

    public static function mark(SeoIssue $issue): string
    {
        return sha1(json_encode($issue->proposal));
    }
}
