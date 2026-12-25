<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** News of a search engine. Not tied to a company. */
class SearchUpdate extends Model
{
    public const SOURCES = ['ranking' => 'Google ranking update', 'google' => 'Google Search blog', 'bing' => 'Bing Webmaster blog'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['begins_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /**
     * Clicks per day in the two weeks after the update next to the two weeks before it.
     *
     * @param  Collection<int, SearchDay>  $days
     * @return ?array{before: int, after: int, change: int} null while there are too few days to say
     */
    public function effect(Collection $days): ?array
    {
        if ($this->source !== 'ranking' || ! $this->ends_at) {
            return null;
        }
        $start = $this->begins_at->copy()->startOfDay();
        $end = $this->ends_at->copy()->startOfDay();
        $before = $days->filter(fn ($d) => $d->day->lt($start) && $d->day->gte($start->copy()->subDays(14)));
        $after = $days->filter(fn ($d) => $d->day->gt($end) && $d->day->lte($end->copy()->addDays(14)));
        // Whole weeks only, as Sundays differ from Mondays.
        if (($n = min(intdiv($before->count(), 7), intdiv($after->count(), 7))) < 1 || ! $was = $before->sortByDesc('day')->take($n * 7)->avg('clicks')) {
            return null;
        }
        $is = $after->sortBy('day')->take($n * 7)->avg('clicks');

        return ['before' => (int) round($was), 'after' => (int) round($is), 'change' => (int) round(($is - $was) / $was * 100)];
    }
}
