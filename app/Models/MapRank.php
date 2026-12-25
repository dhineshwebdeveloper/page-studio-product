<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Where the company stood in Google Maps for one search, seen from nine points. */
class MapRank extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ranks' => 'array', 'created_at' => 'datetime'];
    }

    /** From how many of the nine points the company is among the first three, which Google shows without a click. */
    public function top(): int
    {
        return count(array_filter($this->ranks, fn ($r) => $r !== null && $r <= 3));
    }

    /** The newest result of each search, with the one before as "before". @param  list<string>  $terms */
    public static function newest(array $terms): Collection
    {
        return collect($terms)->map(function ($term) {
            [$now, $before] = self::where('term', $term)->latest('id')->limit(2)->get()->all() + [null, null];

            return $now ? ['now' => $now, 'before' => $before] : null;
        })->filter()->values();
    }
}
