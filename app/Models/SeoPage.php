<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** One page of the website, as the last check saw it. */
class SeoPage extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['indexable' => 'boolean', 'schema_types' => 'array'];
    }
}
