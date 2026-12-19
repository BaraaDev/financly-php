<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes queries to the current workspace and fills workspace_id on create.
 *
 * The scope is a safety net, not authorization: policies still check every action.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $query): void {
            $workspace = app(CurrentWorkspace::class)->workspace();

            if ($workspace !== null) {
                $query->where($query->getModel()->qualifyColumn('workspace_id'), $workspace->id);
            }
        });

        static::creating(function (self $model): void {
            $workspace = app(CurrentWorkspace::class)->workspace();

            if ($model->getAttribute('workspace_id') === null && $workspace !== null) {
                $model->setAttribute('workspace_id', $workspace->id);
            }
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
