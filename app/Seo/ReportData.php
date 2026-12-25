<?php

namespace App\Seo;

use App\Models\AiAnswer;
use App\Models\GoogleConnection;
use App\Models\MapRank;
use App\Models\SearchDay;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Models\TrackedKeyword;
use App\Models\Workspace;

/** What the report says, on the screen and in the monthly email. */
class ReportData
{
    public static function for(Workspace $workspace): array
    {
        $days = SearchDay::calendar(90);
        $old = $days->isNotEmpty() && $days->last()->day->lt(now()->subDays(12)); // Google stopped answering: old numbers are not news.
        $sum = fn ($set) => $set->count() === 28 && ! $old ? ['clicks' => $set->sum('clicks'), 'impressions' => $set->sum('impressions')] : null;

        return [
            'workspace' => $workspace,
            'tz' => $workspace->timezone,
            'last' => SeoReport::where('status', 'done')->latest('id')->first(),
            'scores' => SeoReport::where('status', 'done')->whereNotNull('score')->latest('id')->limit(26)->get(['id', 'score', 'finished_at'])->reverse()->values(),
            'days' => $days, 'now' => $sum($days->take(-28)), 'before' => $sum($days->slice(0, -28)->take(-28)),
            'done' => SeoIssue::whereIn('status', ['fixed', 'watching'])->where('verified_at', '>=', now()->subDays(30))->latest('verified_at')->get(),
            'open' => SeoIssue::whereIn('status', ['open', 'proposed'])->whereIn('level', ['error', 'warning'])->orderByRaw("field(level, 'error', 'warning')")->orderBy('id')->limit(10)->get(),
            'tracked' => TrackedKeyword::whereNotNull('position')->orderBy('position')->limit(15)->get(),
            'winning' => Searches::winning('page')->take(5), 'losing' => Searches::losing('page')->take(5),
            'ai' => GoogleConnection::first()?->ai, 'answers' => AiAnswer::round(),
            'maps' => MapRank::newest($workspace->seo['maps']['terms'] ?? []),
        ];
    }

    /** "+12%" */
    public static function change(int $now, ?int $before): ?string
    {
        if (! $before) {
            return null;
        }
        $d = (int) round(($now - $before) / $before * 100);

        return ($d > 0 ? '+' : '')."$d%";
    }
}
