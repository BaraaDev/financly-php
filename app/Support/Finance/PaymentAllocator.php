<?php

namespace App\Support\Finance;

use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * Decides which installments a payment or forgiveness settles (research R4).
 */
class PaymentAllocator
{
    /**
     * Oldest installment first, interest before principal. More than what is owed is refused (FR-007).
     *
     * @return list<array{installment: DebtInstallment, principal_minor: int, interest_minor: int}>
     */
    public static function allocate(Debt $debt, int $amountMinor): array
    {
        $remaining = $debt->remaining();

        if ($amountMinor <= 0 || $amountMinor > $remaining->getMinorAmount()->toInt()) {
            throw self::overRemaining('amount', $remaining);
        }

        $left = $amountMinor;
        $allocations = [];

        foreach ($debt->installments as $installment) {
            if ($left === 0) {
                break;
            }

            $interest = min($left, $installment->remainingInterestMinor());
            $principal = min($left - $interest, $installment->remainingPrincipalMinor());

            if ($interest + $principal > 0) {
                $allocations[] = ['installment' => $installment, 'principal_minor' => $principal, 'interest_minor' => $interest];
                $left -= $interest + $principal;
            }
        }

        return $allocations;
    }

    /**
     * Forgive principal from the newest installment back, so the nearest due dates stay as they were.
     * Interest not yet paid on an installment whose principal is fully forgiven is waived with it.
     *
     * @return list<array{installment: DebtInstallment, principal_minor: int, interest_minor: int}>
     */
    public static function forgive(Debt $debt, int $principalMinor): array
    {
        $remaining = $debt->remainingPrincipal();

        if ($principalMinor <= 0 || $principalMinor > $remaining->getMinorAmount()->toInt()) {
            throw self::overRemaining('amount', $remaining);
        }

        $left = $principalMinor;
        $allocations = [];

        foreach ($debt->installments->reverse() as $installment) {
            if ($left === 0) {
                break;
            }

            $principal = min($left, $installment->remainingPrincipalMinor());
            $interest = $principal === $installment->remainingPrincipalMinor() ? $installment->remainingInterestMinor() : 0;

            if ($principal + $interest > 0) {
                $allocations[] = ['installment' => $installment, 'principal_minor' => $principal, 'interest_minor' => $interest];
                $left -= $principal;
            }
        }

        return $allocations;
    }

    public static function overRemaining(string $field, Money $remaining): ValidationException
    {
        return ValidationException::withMessages([
            $field => __('debts.errors.over_remaining', ['amount' => MoneyFormatter::number($remaining).' '.MoneyFormatter::currencyLabel($remaining->getCurrency()->getCurrencyCode())]),
        ]);
    }
}
