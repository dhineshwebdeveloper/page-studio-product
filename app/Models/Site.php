<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Publishing\Publisher;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A website approved pages are published to. */
class Site extends Model
{
    use BelongsToWorkspace, HasUlids;

    protected $fillable = ['name', 'kind', 'url', 'username', 'secret', 'settings', 'is_default'];

    protected $attributes = ['settings' => null];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'settings' => 'array', 'is_default' => 'boolean', 'checked_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public static function main(): ?self
    {
        return static::orderByDesc('is_default')->orderBy('id')->first();
    }

    public function publisher(): Publisher
    {
        return Publisher::for($this);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
