<?php

namespace App\Actions\Debts;

use App\Enums\InstallmentFrequency;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Support\Finance\DebtSchedule;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RescheduleDebt
{
    /**
     * Spread the principal still owed over a new schedule. The replaced installments stay for history; nothing is posted (research R6).
     */
    public function handle(Debt $debt, int $count, ?InstallmentFrequency $frequency, CarbonImmutable $firstDueOn, ?InterestTerms $interest = null): Debt
    {
        return DB::transaction(function () use ($debt, $count, $frequency, $firstDueOn, $interest): Debt {
            $current = RecordDebtPayment::lock($debt);
            $open = $current->installments->filter(fn (DebtInstallment $installment): bool => $installment->remainingMinor() > 0);
            $principal = $open->sum(fn (DebtInstallment $installment): int => $installment->remainingPrincipalMinor());

            if ($current->isClosed() || $principal <= 0) {
                throw ValidationException::withMessages(['debt' => __('debts.errors.nothing_left')]);
            }

            DebtInstallment::query()->whereIn('id', $open->modelKeys())->update(['rescheduled_at' => now()]);

            foreach (DebtSchedule::generate(Money::ofMinor($principal, $current->currency), $count, $frequency, $firstDueOn, $interest) as $row) {
                $current->allInstallments()->create([
                    'sequence' => 0,
                    'due_on' => $row['due_on']->toDateString(),
                    'principal_minor' => $row['principal_minor'],
                    'interest_minor' => $row['interest_minor'],
                ]);
            }

            $current->installments()->orderBy('due_on')->orderBy('id')->get()
                ->each(fn (DebtInstallment $installment, int $index) => $installment->update(['sequence' => $index + 1]));

            $current->forceFill(array_filter([
                'frequency' => $frequency,
                'interest_model' => $interest?->model,
                'interest_method' => $interest?->method,
                'rate_period' => $interest?->ratePeriod,
                'interest_rate' => $interest?->ratePercent !== null ? (string) $interest->ratePercent : null,
                'interest_amount_minor' => $interest?->fixedAmountMinor,
            ], fn (mixed $value): bool => $value !== null))->save();

            return $current->refresh();
        });
    }
}
