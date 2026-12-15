<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $fillable = ['action', 'description', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    /** Record what someone did in the current workspace. */
    public static function record(string $action, string $description, array $meta = [], ?Workspace $workspace = null, ?User $by = null): self
    {
        $workspace ??= app(CurrentWorkspace::class)->require();

        return app(CurrentWorkspace::class)->run($workspace, function () use ($action, $description, $meta, $by) {
            $log = new self(['action' => $action, 'description' => $description, 'meta' => $meta ?: null]);
            $log->user_id = $by?->id ?? auth()->id();
            $log->ip = app()->runningInConsole() ? null : request()->ip();
            $log->save();

            return $log;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
