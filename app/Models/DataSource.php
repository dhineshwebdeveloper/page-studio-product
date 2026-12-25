<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Google Sheet or an uploaded CSV file whose rows became pages. Column matches are kept for the next sync. */
class DataSource extends Model
{
    use BelongsToWorkspace, HasUlids;

    protected $fillable = ['page_type_id', 'name', 'kind', 'sheet_id', 'sheet_gid', 'mapping', 'auto_sync'];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'auto_sync' => 'boolean', 'last_result' => 'array', 'removed' => 'array', 'synced_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isSheet(): bool
    {
        return $this->kind === 'sheet';
    }

    /** Rows whose page was deleted here do not come back with the next sync. */
    public static function forget(iterable $pages): void
    {
        foreach (collect($pages)->whereNotNull('data_source_id')->groupBy('data_source_id') as $id => $group) {
            if ($source = self::find($id)) {
                $source->forceFill(['removed' => array_values(array_unique([...($source->removed ?? []), ...$group->pluck('url_path')]))])->save();
            }
        }
    }

    public function pageType(): BelongsTo
    {
        return $this->belongsTo(PageType::class)->withTrashed();
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
