<?php

namespace App\Actions\Debts;

use App\Enums\DebtPaymentKind;
use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\User;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettleDebt
{
    public function __construct(
        private RecordDebtPayment $payments,
        private ForgiveDebt $forgive,
    ) {}

    /**
     * Close a debt for less than is owed: the amount agreed is a payment, the rest of the principal is forgiven (FR-009, research R6).
     */
    public function handle(Debt $debt, Money $amount, CarbonImmutable $on, MoneyAccount $account, ?Money $accountAmount = null, ?string $note = null, ?User $actor = null): Debt
    {
        return DB::transaction(function () use ($debt, $amount, $on, $account, $accountAmount, $note, $actor): Debt {
            if ($debt->isClosed()) {
                throw ValidationException::withMessages(['debt' => __('debts.errors.closed')]);
            }

            if ($amount->isPositive()) {
                $this->payments->handle($debt, $amount, $on, $account, $accountAmount, $note, $actor);
            }

            $current = RecordDebtPayment::lock($debt);
            $principal = $current->remainingPrincipal()->getMinorAmount()->toInt();

            if ($principal > 0) {
                $this->forgive->record($current, $principal, DebtPaymentKind::Forgiveness, $on, $note, $actor);
            }

            $current->forceFill(['closed_reason' => 'settled', 'closed_at' => now()])->save();

            return $current;
        });
    }
}
