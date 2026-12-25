<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** One check of a company's website. */
class SeoReport extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'running', 'pages' => 0, 'good_pages' => 0, 'is_complete' => true, 'tools' => null, 'counts' => null, 'summary' => null, 'score' => null, 'error' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return ['tools' => 'array', 'counts' => 'array', 'is_complete' => 'boolean', 'finished_at' => 'datetime'];
    }
}
