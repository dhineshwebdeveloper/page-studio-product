<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One planned page, or one page to improve, with its brief. */
class SeoIdea extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'url' => null, 'page_id' => null];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    protected function casts(): array
    {
        return ['brief' => 'array'];
    }
}
