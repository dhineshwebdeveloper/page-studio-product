<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Seo\Kinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One problem at one address, from found to proven gone:
 * open -> preparing (AI) -> proposed -> applying (approved) -> checking (live page) -> fixed, or watching for rankings.
 * closed: no longer reported. ignored: a person said leave it.
 */
class SeoIssue extends Model
{
    use BelongsToWorkspace;

    public const BUSY = ['preparing', 'applying', 'checking'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'page_id' => null, 'details' => null, 'proposal' => null, 'result' => null, 'error' => null, 'approved_by' => null, 'approved_at' => null, 'verified_at' => null];

    protected function casts(): array
    {
        return ['problems' => 'array', 'details' => 'array', 'proposal' => 'array', 'result' => 'array', 'approved_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function heading(): string
    {
        return Kinds::ALL[$this->kind]['name'];
    }

    public function advice(): string
    {
        return Kinds::ALL[$this->kind]['advice'];
    }

    public function path(): string
    {
        return parse_url($this->url, PHP_URL_PATH) ?: '/';
    }

    /** Take the row for one step. False when someone else was first. @param  string|list<string>  $from */
    public function claim(string|array $from, string $to, array $extra = []): bool
    {
        $done = self::whereKey($this->id)->whereIn('status', (array) $from)->update(['status' => $to, 'error' => null] + $extra);

        return (bool) $done;
    }
}
