<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Seo\SeoTool;
use Illuminate\Database\Eloquent\Model;

/** A company's own key for Semrush or Ahrefs. */
class SeoConnection extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['tool', 'api_key', 'country', 'with_audit', 'last_error', 'synced_at'];

    protected $attributes = ['country' => 'us', 'with_audit' => false, 'last_error' => null, 'synced_at' => null];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'with_audit' => 'boolean', 'synced_at' => 'datetime'];
    }

    public function client(): SeoTool
    {
        return SeoTool::for($this);
    }
}
