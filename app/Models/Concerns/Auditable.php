<?php

namespace App\Models\Concerns;

use App\Models\AuditRecord;
use Illuminate\Support\Arr;

/**
 * Records who created, changed or deleted a model, with the before and after values (FR-036).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (self $model): void {
            $model->recordAudit('created', [], $model->auditableValues($model->getAttributes()));
        });

        static::updated(function (self $model): void {
            $new = $model->auditableValues($model->getChanges());

            if ($new === []) {
                return;
            }

            $old = [];

            foreach (array_keys($new) as $attribute) {
                $old[$attribute] = $model->getRawOriginal($attribute);
            }

            $model->recordAudit('updated', $old, $new);
        });

        static::deleted(function (self $model): void {
            $model->recordAudit('deleted', $model->auditableValues($model->getAttributes()), []);
        });
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function recordAudit(string $event, array $old = [], array $new = []): AuditRecord
    {
        $request = request();

        return AuditRecord::create([
            'workspace_id' => $this->auditWorkspaceId(),
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => $this->getMorphClass(),
            'auditable_id' => $this->getKey(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() ? mb_substr($request->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    protected function auditWorkspaceId(): ?int
    {
        return $this->getAttribute('workspace_id');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function auditableValues(array $attributes): array
    {
        $excluded = array_merge(['created_at', 'updated_at', 'request_fingerprint'], $this->getHidden());

        return Arr::except($attributes, $excluded);
    }
}
