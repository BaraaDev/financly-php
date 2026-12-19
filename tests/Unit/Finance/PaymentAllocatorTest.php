<?php

use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\Workspace;
use App\Support\Finance\PaymentAllocator;
use Illuminate\Validation\ValidationException;

/**
 * @param  list<array{installment: DebtInstallment, principal_minor: int, interest_minor: int}>  $allocations
 * @return list<array{0: int, 1: int, 2: int}>
 */
function allocationRows(array $allocations): array
{
    return array_map(fn (array $row): array => [$row['installment']->sequence, $row['principal_minor'], $row['interest_minor']], $allocations);
}

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
});

it('settles the oldest installment first', function () {
    $debt = Debt::factory()->for($this->workspace)->withInstallments(6)->create()->load('installments');

    expect(allocationRows(PaymentAllocator::allocate($debt, 200_000)))->toBe([[1, 200_000, 0]]);
});

it('spans installments and leaves a partial one', function () {
    $debt = Debt::factory()->for($this->workspace)->withInstallments(6)->create()->load('installments');

    expect(allocationRows(PaymentAllocator::allocate($debt, 320_000)))->toBe([[1, 200_000, 0], [2, 120_000, 0]]);
});

it('pays interest before principal within each installment', function () {
    $debt = Debt::factory()->for($this->workspace)->withInterest(12, 'yearly', 'simple')->withInstallments(2, 'monthly', '2026-09-05')->create()->load('installments');
    $first = $debt->installments[0];

    expect(allocationRows(PaymentAllocator::allocate($debt, $first->interest_minor + 1_000)))
        ->toBe([[1, 1_000, $first->interest_minor]]);
});

it('refuses more than what is left', function () {
    $debt = Debt::factory()->for($this->workspace)->withInstallments(6)->create()->load('installments');

    expect(fn () => PaymentAllocator::allocate($debt, 1_200_001))->toThrow(ValidationException::class);
});

it('forgives from the newest installment back and waives its unpaid interest', function () {
    $debt = Debt::factory()->for($this->workspace)->withInterest(12, 'yearly', 'simple')->withInstallments(3, 'monthly', '2026-09-05')->create()->load('installments');
    $last = $debt->installments[2];

    expect(allocationRows(PaymentAllocator::forgive($debt, $last->principal_minor + 100)))
        ->toBe([[3, $last->principal_minor, $last->interest_minor], [2, 100, 0]]);
});
