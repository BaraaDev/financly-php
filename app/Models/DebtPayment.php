<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\DebtPaymentKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money received or paid against a debt, or an amount forgiven or written off. Each has its own journal entry.
 */
#[Fillable([
    'workspace_id', 'debt_id', 'kind', 'paid_on', 'amount_minor', 'currency', 'money_account_id', 'account_amount_minor',
    'note', 'journal_entry_id', 'client_request_id', 'request_fingerprint', 'created_by',
])]
class DebtPayment extends Model
{
    use Auditable, BelongsToWorkspace, HasUlids, SoftDeletes;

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
            'kind' => DebtPaymentKind::class,
            'paid_on' => 'immutable_date',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'amount_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Debt, $this>
     */
    public function debt(): BelongsTo
    {
        return $this->belongsTo(Debt::class);
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return HasMany<DebtPaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(DebtPaymentAllocation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function principalMinor(): int
    {
        return (int) $this->allocations->sum('principal_minor');
    }

    public function interestMinor(): int
    {
        return (int) $this->allocations->sum('interest_minor');
    }
}
