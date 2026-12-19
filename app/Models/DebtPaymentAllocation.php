<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The part of a payment or forgiveness that went to one installment, split into principal and interest (research R4).
 */
#[Fillable(['debt_payment_id', 'debt_installment_id', 'principal_minor', 'interest_minor'])]
class DebtPaymentAllocation extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'principal_minor' => 'integer',
            'interest_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DebtPayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(DebtPayment::class, 'debt_payment_id');
    }

    /**
     * @return BelongsTo<DebtInstallment, $this>
     */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(DebtInstallment::class, 'debt_installment_id');
    }
}
