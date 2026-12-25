<?php

namespace App\Models;

use App\Enums\PageStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One data row and the page written from it. */
class Page extends Model
{
    use BelongsToWorkspace, HasUlids;

    protected $fillable = ['page_type_id', 'data_source_id', 'url_path', 'title', 'values', 'problems'];

    protected $attributes = ['status' => 'waiting', 'data_changed' => false, 'revision' => 0, 'content' => null, 'live_revision' => null, 'outline' => null];

    protected function casts(): array
    {
        return [
            'values' => 'array',
            'outline' => 'array',
            'problems' => 'array',
            'status' => PageStatus::class,
            'data_changed' => 'boolean',
            'content' => 'array',
            'issues' => 'array',
            'written_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'queries' => 'array',
            'speed' => 'array',
            'speed_checked_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** Visitors can see a version of this page now, maybe an older one. */
    public function isOnline(): bool
    {
        return $this->live_revision !== null;
    }

    /** Where the page goes back to when the AI does not write it after all. */
    public function restingStatus(): PageStatus
    {
        return $this->content ? PageStatus::ToCheck : PageStatus::Waiting;
    }

    /** @return list<array{level: string, code: string, message: string}> */
    public function mustFix(): array
    {
        return array_values(array_filter($this->issues ?? [], fn ($i) => $i['level'] === 'must'));
    }

    public function pageType(): BelongsTo
    {
        return $this->belongsTo(PageType::class)->withTrashed();
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PageComment::class);
    }
}
