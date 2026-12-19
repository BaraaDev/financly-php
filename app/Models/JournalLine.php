<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\Side;
use App\Ledger\Exceptions\ImmutableEntry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'journal_entry_id', 'workspace_id', 'ledger_account_id', 'party_id', 'side',
    'amount_minor', 'currency', 'rate', 'base_amount_minor', 'base_currency', 'memo',
])]
class JournalLine extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableEntry);
        static::deleting(fn () => throw new ImmutableEntry);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'side' => Side::class,
            'rate' => 'decimal:10',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'base_amount' => MoneyCast::class.':base_amount_minor,base_currency',
        ];
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
