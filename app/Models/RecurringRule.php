<?php

namespace App\Models;

use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Enums\RecurrenceMode;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\RecurringRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Repeats an income or expense (FR-021). Dates are always computed from starts_on (App\Support\Finance\RecurrenceSchedule).
 *
 * @property array{kind: string, amount: string, money_account: string, category: string, party: ?string, description: string, note: ?string} $template
 */
#[Fillable([
    'workspace_id', 'template', 'frequency', 'interval', 'starts_on', 'end_mode', 'ends_on', 'max_occurrences', 'mode',
    'occurrences_count', 'next_due_on', 'paused_at', 'pause_reason', 'finished_at', 'created_by',
])]
class RecurringRule extends Model
{
    /** @use HasFactory<RecurringRuleFactory> */
    use Auditable, BelongsToWorkspace, HasFactory, HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'template' => 'array',
            'frequency' => RecurrenceFrequency::class,
            'interval' => 'integer',
            'starts_on' => 'immutable_date',
            'end_mode' => RecurrenceEnd::class,
            'ends_on' => 'immutable_date',
            'max_occurrences' => 'integer',
            'mode' => RecurrenceMode::class,
            'occurrences_count' => 'integer',
            'next_due_on' => 'immutable_date',
            'paused_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<RecurringOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        return $this->hasMany(RecurringOccurrence::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /**
     * @param  Builder<RecurringRule>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNull('paused_at')->whereNull('finished_at');
    }
}
