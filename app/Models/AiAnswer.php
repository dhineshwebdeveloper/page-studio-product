<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** What an AI assistant said to a question a customer might ask, and whether it named the company. */
class AiAnswer extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['named' => 'boolean', 'linked' => 'boolean', 'rivals' => 'array', 'sources' => 'array', 'asked_at' => 'datetime'];
    }

    /** The newest round of answers, or the one before it. @return Collection<int, self> */
    public static function round(int $back = 0): Collection
    {
        $when = self::toBase()->select('asked_at')->distinct()->orderByDesc('asked_at')->skip($back)->value('asked_at');

        return $when ? self::where('asked_at', $when)->orderBy('id')->get() : new Collection;
    }

    /** Questions where no assistant named or linked the company. @return Collection<int, string> */
    public static function missed(): Collection
    {
        return self::round()->groupBy('question')->filter(fn ($g) => ! $g->contains(fn ($a) => $a->named || $a->linked))->keys()->map(fn ($q) => (string) $q);
    }
}
