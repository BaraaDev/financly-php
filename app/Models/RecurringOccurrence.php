<?php

namespace App\Models;

use App\Enums\OccurrenceStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\RecurringOccurrenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One due date of a recurring rule. The unique (rule, due_on) key makes the daily process run exactly once (FR-022).
 */
#[Fillable(['workspace_id', 'recurring_rule_id', 'sequence', 'due_on', 'status', 'transaction_id', 'decided_by', 'decided_at'])]
class RecurringOccurrence extends Model
{
    /** @use HasFactory<RecurringOccurrenceFactory> */
    use Auditable, BelongsToWorkspace, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'status' => OccurrenceStatus::class,
            'sequence' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RecurringRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @param  Builder<RecurringOccurrence>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', OccurrenceStatus::Waiting);
    }
}
