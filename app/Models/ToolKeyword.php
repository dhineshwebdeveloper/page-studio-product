<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A search for which Semrush or Ahrefs found this website or a competitor. */
class ToolKeyword extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    public $timestamps = false;
}
