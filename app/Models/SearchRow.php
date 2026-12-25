<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** What Search Console says about one page, or one page and one search. */
class SearchRow extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['position' => 'float', 'prev_position' => 'float'];
    }
}
