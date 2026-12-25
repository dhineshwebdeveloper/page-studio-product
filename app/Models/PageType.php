<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\PageTypes\PageTypeSchema;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A company's recipe for one kind of page ("service in city"): the data each row needs, the URL,
 * the sections the AI writes, the writing brief and the quality rules. Edited in the page-type builder.
 */
class PageType extends Model
{
    use BelongsToWorkspace, HasUlids, SoftDeletes;

    protected $fillable = ['name', 'description', 'status', 'url_pattern', 'fields', 'seo', 'sections', 'writing', 'rules'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'seo' => 'array',
            'sections' => 'array',
            'writing' => 'array',
            'rules' => 'array',
            'version' => 'integer',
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

    /** The recipe as plain arrays, with defaults for settings added after it was saved. */
    public function definition(): array
    {
        return [
            'name' => $this->name,
            'url_pattern' => $this->url_pattern,
            'fields' => array_values($this->fields ?? []),
            'seo' => array_merge(PageTypeSchema::defaultSeo(), $this->seo ?? []),
            'sections' => array_values($this->sections ?? []),
            'writing' => array_merge(PageTypeSchema::defaultWriting(), $this->writing ?? []),
            'rules' => array_merge(PageTypeSchema::defaultRules(), $this->rules ?? []),
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
