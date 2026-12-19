<?php

namespace App\Support\Finance;

use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Builds installment schedules that add up exactly: rounding remainders go on the last installment (SC-003, research R3).
 */
class DebtSchedule
{
    public const SCALE = 20;

    /**
     * @return list<array{sequence: int, due_on: CarbonImmutable, principal_minor: int, interest_minor: int}>
     */
    public static function generate(Money $principal, int $count, ?InstallmentFrequency $frequency, CarbonImmutable $firstDueOn, ?InterestTerms $interest = null): array
    {
        if ($count < 1 || ($count > 1 && $frequency === null)) {
            throw new InvalidArgumentException('A schedule needs at least one installment and a frequency for more than one.');
        }

        $principalMinor = $principal->getMinorAmount()->toInt();
        $interest ??= InterestTerms::none();
        $frequency ??= InstallmentFrequency::Monthly;

        $rows = $interest->model === InterestModel::Rate && $interest->method === InterestMethod::ReducingBalance
            ? self::reducingBalance($principalMinor, $count, $interest->periodicRate($frequency))
            : self::evenRows($principalMinor, $count, self::flatInterest($principalMinor, $count, $frequency, $interest));

        return array_map(fn (int $index): array => [
            'sequence' => $index + 1,
            'due_on' => self::dueOn($firstDueOn, $frequency, $index),
            'principal_minor' => $rows[$index][0],
            'interest_minor' => $rows[$index][1],
        ], array_keys($rows));
    }

    /**
     * Split an amount into equal parts, the remainder on the last one.
     *
     * @return list<int>
     */
    public static function split(int $totalMinor, int $count): array
    {
        $part = intdiv($totalMinor, $count);
        $parts = array_fill(0, $count, $part);
        $parts[$count - 1] = $totalMinor - $part * ($count - 1);

        return $parts;
    }

    public static function dueOn(CarbonImmutable $first, InstallmentFrequency $frequency, int $index): CarbonImmutable
    {
        return match ($frequency) {
            InstallmentFrequency::Weekly => $first->addWeeks($index),
            InstallmentFrequency::Monthly => $first->addMonthsNoOverflow($index),
            InstallmentFrequency::Quarterly => $first->addMonthsNoOverflow(3 * $index),
            InstallmentFrequency::Yearly => $first->addYearsNoOverflow($index),
        };
    }

    /**
     * Total interest for no interest, a fixed amount, or a simple rate on the full principal for every period.
     */
    private static function flatInterest(int $principalMinor, int $count, InstallmentFrequency $frequency, InterestTerms $interest): int
    {
        return match ($interest->model) {
            InterestModel::None => 0,
            InterestModel::FixedAmount => (int) $interest->fixedAmountMinor,
            InterestModel::Rate => BigDecimal::of($principalMinor)
                ->multipliedBy($interest->periodicRate($frequency))
                ->multipliedBy($count)
                ->toScale(0, RoundingMode::HalfEven)
                ->toInt(),
        };
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private static function evenRows(int $principalMinor, int $count, int $interestMinor): array
    {
        $principals = self::split($principalMinor, $count);
        $interests = self::split($interestMinor, $count);

        return array_map(fn (int $index): array => [$principals[$index], $interests[$index]], array_keys($principals));
    }

    /**
     * Equal payments P·i / (1 − (1 + i)^−n); each row's interest is on the balance still owed, the last row clears the balance.
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function reducingBalance(int $principalMinor, int $count, BigDecimal $rate): array
    {
        if ($rate->isZero()) {
            return self::evenRows($principalMinor, $count, 0);
        }

        $growth = BigDecimal::one()->plus($rate)->power($count);
        $payment = BigDecimal::of($principalMinor)
            ->multipliedBy($rate)
            ->multipliedBy($growth)
            ->dividedBy($growth->minus(1), self::SCALE, RoundingMode::HalfEven)
            ->toScale(0, RoundingMode::HalfEven)
            ->toInt();

        $balance = $principalMinor;
        $rows = [];

        for ($index = 0; $index < $count; $index++) {
            $interest = BigDecimal::of($balance)->multipliedBy($rate)->toScale(0, RoundingMode::HalfEven)->toInt();
            $principal = $index === $count - 1 ? $balance : max(0, min($balance, $payment - $interest));
            $rows[] = [$principal, $interest];
            $balance -= $principal;
        }

        return $rows;
    }
}
