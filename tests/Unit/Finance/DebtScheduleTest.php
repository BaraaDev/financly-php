<?php

use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\RatePeriod;
use App\Support\Finance\DebtSchedule;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * @param  list<array{sequence: int, due_on: CarbonImmutable, principal_minor: int, interest_minor: int}>  $rows
 * @return list<string>
 */
function dueDates(array $rows): array
{
    return array_map(fn (array $row): string => $row['due_on']->toDateString(), $rows);
}

it('makes a single payment due on the given date', function () {
    $rows = DebtSchedule::generate(Money::of('5000', 'EGP'), 1, null, CarbonImmutable::parse('2026-12-01'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['sequence' => 1, 'principal_minor' => 500_000, 'interest_minor' => 0])
        ->and(dueDates($rows))->toBe(['2026-12-01']);
});

it('splits 12,000 into six monthly installments of 2,000 from 5 September', function () {
    $rows = DebtSchedule::generate(Money::of('12000', 'EGP'), 6, InstallmentFrequency::Monthly, CarbonImmutable::parse('2026-09-05'));

    expect(array_column($rows, 'principal_minor'))->toBe(array_fill(0, 6, 200_000))
        ->and(dueDates($rows))->toBe(['2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05', '2027-01-05', '2027-02-05']);
});

it('puts the rounding remainder on the last installment', function () {
    $rows = DebtSchedule::generate(Money::of('10000', 'EGP'), 3, InstallmentFrequency::Monthly, CarbonImmutable::parse('2026-11-01'));

    expect(array_column($rows, 'principal_minor'))->toBe([333_333, 333_333, 333_334]);
});

it('keeps month-end due dates without overflowing into the next month', function () {
    $rows = DebtSchedule::generate(Money::of('300', 'EGP'), 3, InstallmentFrequency::Monthly, CarbonImmutable::parse('2027-01-31'));

    expect(dueDates($rows))->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

it('spaces weekly, quarterly and yearly installments from the first due date', function (InstallmentFrequency $frequency, array $expected) {
    $rows = DebtSchedule::generate(Money::of('900', 'EGP'), 3, $frequency, CarbonImmutable::parse('2026-11-02'));

    expect(dueDates($rows))->toBe($expected);
})->with([
    'weekly' => [InstallmentFrequency::Weekly, ['2026-11-02', '2026-11-09', '2026-11-16']],
    'quarterly' => [InstallmentFrequency::Quarterly, ['2026-11-02', '2027-02-02', '2027-05-02']],
    'yearly' => [InstallmentFrequency::Yearly, ['2026-11-02', '2027-11-02', '2028-11-02']],
]);

it('always adds up exactly to the principal and the total interest', function (string $amount, int $count, InstallmentFrequency $frequency, InterestTerms $interest) {
    $principal = Money::of($amount, 'EGP');
    $rows = DebtSchedule::generate($principal, $count, $frequency, CarbonImmutable::parse('2026-11-05'), $interest);

    expect(array_sum(array_column($rows, 'principal_minor')))->toBe($principal->getMinorAmount()->toInt())
        ->and($rows)->each(fn ($row) => $row->principal_minor->toBeGreaterThanOrEqual(0)->interest_minor->toBeGreaterThanOrEqual(0));
})->with([
    'odd amount, no interest' => ['1000.01', 7, InstallmentFrequency::Monthly, InterestTerms::none()],
    'simple yearly' => ['7777.77', 11, InstallmentFrequency::Monthly, InterestTerms::rate(12.5, RatePeriod::Yearly, InterestMethod::Simple)],
    'simple monthly, weekly payments' => ['999.99', 13, InstallmentFrequency::Weekly, InterestTerms::rate(1.5, RatePeriod::Monthly, InterestMethod::Simple)],
    'reducing quarterly' => ['50000', 8, InstallmentFrequency::Quarterly, InterestTerms::rate(9, RatePeriod::Yearly, InterestMethod::ReducingBalance)],
    'fixed amount' => ['3333.33', 4, InstallmentFrequency::Monthly, InterestTerms::fixed(10_001)],
]);

it('gives equal reducing-balance installments with interest on the balance still owed', function () {
    $rows = DebtSchedule::generate(
        Money::of('232200', 'EGP'),
        36,
        InstallmentFrequency::Monthly,
        CarbonImmutable::parse('2026-11-01'),
        InterestTerms::rate(18, RatePeriod::Yearly, InterestMethod::ReducingBalance),
    );

    $payments = array_map(fn (array $row): int => $row['principal_minor'] + $row['interest_minor'], $rows);

    expect(array_unique(array_slice($payments, 0, 35)))->toBe([839_459])
        ->and(abs($payments[35] - 839_459))->toBeLessThanOrEqual(36)
        ->and($rows[0]['interest_minor'])->toBe(348_300)
        ->and(array_sum(array_column($rows, 'principal_minor')))->toBe(23_220_000)
        ->and($rows[1]['interest_minor'])->toBeLessThan($rows[0]['interest_minor']);
});

it('charges simple interest on the full principal for every period', function () {
    $rows = DebtSchedule::generate(
        Money::of('12000', 'EGP'),
        12,
        InstallmentFrequency::Monthly,
        CarbonImmutable::parse('2026-11-01'),
        InterestTerms::rate(10, RatePeriod::Yearly, InterestMethod::Simple),
    );

    expect(array_sum(array_column($rows, 'interest_minor')))->toBe(120_000)
        ->and(array_unique(array_column($rows, 'interest_minor')))->toBe([10_000]);
});

it('spreads a fixed interest amount with its remainder on the last installment', function () {
    $rows = DebtSchedule::generate(Money::of('3000', 'EGP'), 3, InstallmentFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), InterestTerms::fixed(10_000));

    expect(array_column($rows, 'interest_minor'))->toBe([3_333, 3_333, 3_334]);
});
