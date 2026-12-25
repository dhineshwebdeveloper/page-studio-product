<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Clicks and views of the whole website on one day. */
class SearchDay extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    public $timestamps = false;

    /** Every day up to the newest one. Google leaves out days on which nobody saw the website; those count as 0. */
    public static function calendar(int $days = 500): Collection
    {
        $rows = self::orderByDesc('day')->limit($days)->get()->keyBy(fn ($d) => $d->day->toDateString());
        if ($rows->isEmpty()) {
            return $rows->values();
        }
        $out = collect();
        for ($day = $rows->last()->day->copy(), $end = $rows->first()->day; $day->lte($end); $day->addDay()) {
            $out->push($rows[$day->toDateString()] ?? new self(['day' => $day->copy(), 'clicks' => 0, 'impressions' => 0, 'position' => null]));
        }

        return $out->take(-$days)->values();
    }

    protected function casts(): array
    {
        return ['day' => 'date', 'position' => 'float'];
    }
}
