<?php

namespace App\Actions\Debts;

use App\Enums\DebtPaymentKind;
use App\Models\Debt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WriteOffDebt
{
    public function __construct(private ForgiveDebt $forgive) {}

    /**
     * Write off what is left of a debt owed to me as a bad debt and close it, out of the outstanding totals (FR-009).
     */
    public function handle(Debt $debt, CarbonImmutable $on, ?string $note = null, ?User $actor = null): Debt
    {
        return DB::transaction(function () use ($debt, $on, $note, $actor): Debt {
            $current = RecordDebtPayment::lock($debt);
            $principal = $current->remainingPrincipal()->getMinorAmount()->toInt();

            if ($current->isClosed() || $principal <= 0) {
                throw ValidationException::withMessages(['debt' => __('debts.errors.nothing_left')]);
            }

            $this->forgive->record($current, $principal, DebtPaymentKind::WriteOff, $on, $note, $actor);
            $current->forceFill(['closed_reason' => 'written_off', 'closed_at' => now()])->save();

            return $current;
        });
    }
}
