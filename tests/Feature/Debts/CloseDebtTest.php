<?php

use App\Actions\Debts\ForgiveDebt;
use App\Actions\Debts\RescheduleDebt;
use App\Actions\Debts\SettleDebt;
use App\Actions\Debts\WriteOffDebt;
use App\Enums\DebtDirection;
use App\Enums\DebtStatus;
use App\Enums\InstallmentFrequency;
use App\Enums\PeriodStatus;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\DebtSummary;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->party = Party::factory()->for($this->workspace)->create();
});

function balanced(Workspace $workspace): bool
{
    return app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2030-01-01'))->isBalanced();
}

it('reschedules the remaining 8,000 into four installments and keeps the old ones', function () {
    $debt = lend($this->workspace, $this->party, '12000', $this->nbe, installments: 6);
    payDebt($debt, '4000', $this->nbe, '2026-09-28');

    $debt = app(RescheduleDebt::class)->handle($debt, 4, InstallmentFrequency::Monthly, CarbonImmutable::parse('2026-11-01'));
    $debt->load('installments', 'allInstallments');

    expect($debt->installments->where('due_on', '>=', CarbonImmutable::parse('2026-11-01'))->pluck('principal_minor')->all())->toBe([200_000, 200_000, 200_000, 200_000])
        ->and($debt->allInstallments->whereNotNull('rescheduled_at'))->toHaveCount(4)
        ->and($debt->remaining()->getMinorAmount()->toInt())->toBe(800_000)
        ->and($debt->installments->pluck('sequence')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and(ledgerBalance($this->workspace, 'receivables', $this->party))->toBe(800_000);
});

it('settles 5,000 for 4,000 and forgives the rest as a bad debt', function () {
    $debt = lend($this->workspace, $this->party, '5000', $this->nbe);

    $debt = app(SettleDebt::class)->handle($debt, Money::of('4000', 'EGP'), CarbonImmutable::parse('2026-10-01'), $this->nbe);

    expect($debt->closed_reason)->toBe('settled')
        ->and($debt->refresh()->load('installments', 'payments')->status())->toBe(DebtStatus::Settled)
        ->and(ledgerBalance($this->workspace, 'bad_debts'))->toBe(100_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->party))->toBe(0)
        ->and(balanced($this->workspace))->toBeTrue();
});

it('forgives part of a debt I owe as other income', function () {
    $loan = lend($this->workspace, $this->party, '3000', $this->nbe, direction: DebtDirection::IOwe, installments: 3);

    app(ForgiveDebt::class)->handle($loan, Money::of('1000', 'EGP'), CarbonImmutable::parse('2026-10-01'));
    $loan->refresh()->load('installments');

    expect(ledgerBalance($this->workspace, 'other_income'))->toBe(-100_000)
        ->and(ledgerBalance($this->workspace, 'payables', $this->party))->toBe(-200_000)
        ->and($loan->installments[2]->remainingMinor())->toBe(0)
        ->and($loan->remaining()->getMinorAmount()->toInt())->toBe(200_000);
});

it('writes off 10,000 and leaves it out of the outstanding totals', function () {
    $debt = lend($this->workspace, $this->party, '10000', $this->nbe);

    app(WriteOffDebt::class)->handle($debt, CarbonImmutable::parse('2026-10-01'));

    expect($debt->refresh()->closed_reason)->toBe('written_off')
        ->and(ledgerBalance($this->workspace, 'bad_debts'))->toBe(1_000_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->party))->toBe(0)
        ->and(DebtSummary::for($this->workspace)['owed_to_me']->isZero())->toBeTrue()
        ->and(balanced($this->workspace))->toBeTrue();
});

it('refuses to write off into a closed month and leaves nothing behind', function () {
    $debt = lend($this->workspace, $this->party, '1000', $this->nbe);
    app(LedgerPoster::class)->periodFor($this->workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);

    expect(fn () => app(WriteOffDebt::class)->handle($debt, CarbonImmutable::parse('2026-09-15')))->toThrow(PeriodClosed::class)
        ->and($debt->refresh()->closed_reason)->toBeNull()
        ->and(DebtPayment::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($debt->installments[0]->forgiven_minor)->toBe(0);
});
