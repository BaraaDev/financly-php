<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\ApplePayPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment the iPhone reported right after Apple Pay was used. It waits until a member picks the account
 * and category, then becomes an expense (transaction_id).
 */
#[Fillable(['workspace_id', 'number', 'currency', 'merchant', 'card', 'paid_on', 'transaction_id', 'created_by'])]
class ApplePayPayment extends Model
{
    /** @use HasFactory<ApplePayPaymentFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @param  Builder<ApplePayPayment>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('transaction_id');
    }
}
