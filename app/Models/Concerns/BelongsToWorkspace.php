<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * For every table that holds one company's data.
 * Reads only see the current workspace's rows (no workspace set = no rows: fail closed),
 * and new rows get the current workspace automatically.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $query) {
            $id = app(CurrentWorkspace::class)->id();
            $column = $query->getModel()->qualifyColumn('workspace_id');
            $id === null ? $query->whereRaw('1 = 0') : $query->where($column, $id);
        });

        static::creating(function ($model) {
            $current = app(CurrentWorkspace::class)->id();
            if (! $model->workspace_id) {
                $model->workspace_id = $current ?? throw new RuntimeException('Cannot save '.static::class.' without a workspace.');
            } elseif ($current !== null && (int) $model->workspace_id !== $current) {
                throw new RuntimeException('Cannot save '.static::class.' into another workspace.');
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
