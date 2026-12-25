<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A website that links to a competitor but not to us. */
class LinkProspect extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['rivals' => 'array'];
    }
}
