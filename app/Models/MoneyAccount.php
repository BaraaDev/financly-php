<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\MoneyAccountKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\MoneyAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place where money is kept. Its balance is the balance of its own ledger sub-account (FR-002); nothing is stored here.
 */
#[Fillable([
    'workspace_id', 'kind', 'name', 'institution', 'currency', 'ledger_account_id', 'opening_balance_minor', 'opened_on',
    'low_balance_minor', 'credit_limit_minor', 'payment_day', 'sort_order', 'archived_at', 'created_by',
])]
class MoneyAccount extends Model
{
    /** @use HasFactory<MoneyAccountFactory> */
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
            'kind' => MoneyAccountKind::class,
            'opened_on' => 'immutable_date',
            'opening_balance' => MoneyCast::class.':opening_balance_minor,currency',
            'low_balance' => MoneyCast::class.':low_balance_minor,currency',
            'credit_limit' => MoneyCast::class.':credit_limit_minor,currency',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<MoneyAccount>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<MoneyAccount>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /**
     * @param  Builder<MoneyAccount>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
