<?php

namespace App\Actions\Debts;

use App\Enums\DebtPaymentKind;
use App\Ledger\LedgerPoster;
use App\Models\DebtPayment;
use App\Models\DebtPaymentAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteDebtPayment
{
    public function __construct(private LedgerPoster $poster) {}

    /**
     * Reverse the payment's entry on its own date and give the amounts back to its installments (FR-008).
     * A payment on installments that were later rescheduled stays: the new schedule was built without it.
     */
    public function handle(DebtPayment $payment, ?User $actor = null): void
    {
        DB::transaction(function () use ($payment, $actor): void {
            RecordDebtPayment::lock($payment->debt);
            $current = DebtPayment::query()->withoutGlobalScope('workspace')->with('allocations.installment')->lockForUpdate()->findOrFail($payment->id);

            if ($current->allocations->contains(fn (DebtPaymentAllocation $allocation): bool => $allocation->installment->rescheduled_at !== null)) {
                throw ValidationException::withMessages(['payment' => __('debts.errors.payment_rescheduled')]);
            }

            $forgiven = $current->kind !== DebtPaymentKind::Payment;

            foreach ($current->allocations as $allocation) {
                $allocation->installment->decrement($forgiven ? 'forgiven_minor' : 'paid_principal_minor', $allocation->principal_minor);
                $allocation->installment->decrement($forgiven ? 'forgiven_interest_minor' : 'paid_interest_minor', $allocation->interest_minor);
            }

            $entry = $current->journalEntry()->withoutGlobalScope('workspace')->sole();
            $this->poster->reverse($entry, $entry->posted_on, $actor);

            $current->allocations()->delete();
            $current->delete();
        });
    }
}
