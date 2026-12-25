<?php

namespace App\Seo;

use App\Models\SearchRow;
use App\Models\ToolKeyword;
use App\Models\TrackedKeyword;

/** Writes down today's place of every followed search. */
class TrackedKeywords
{
    public const MOST = 200;

    private const DAYS = 120;

    public static function update(): void
    {
        foreach (TrackedKeyword::all() as $k) {
            // Google's own number first: it is the average of what people really saw.
            $row = SearchRow::where('kind', 'term')->where('term', $k->term)->orderByDesc('impressions')->first();
            $source = $row ? 'google' : null;
            if (! $row && $row = ToolKeyword::where('own', true)->where('term', $k->term)->orderBy('position')->first()) {
                $source = $row->tool;
            }
            $history = array_values(array_filter($k->history ?? [], fn ($h) => $h['d'] !== now()->toDateString()));
            $history[] = ['d' => now()->toDateString(), 'p' => $row ? (float) $row->position : null];
            $k->update(['position' => $row?->position, 'source' => $source, 'url' => $row?->url, 'history' => array_slice($history, -self::DAYS)]);
        }
    }
}
