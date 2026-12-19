<?php

use App\Actions\Debts\DeleteDebtPayment;
use App\Enums\DebtDirection;
use App\Enums\DebtStatus;
use App\Enums\EntryKind;
use App\Enums\InstallmentStatus;
use App\Enums\InterestMethod;
use App\Enums\PeriodStatus;
use App\Enums\RatePeriod;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Models\DebtPayment;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\InterestTerms;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
    $this->debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6);
});

it('pays the first installment, then part of the second', function () {
    payDebt($this->debt, '2000', $this->nbe, '2026-09-05');
    payDebt($this->debt, '1200', $this->nbe, '2026-10-01');
    $debt = $this->debt->refresh()->load('installments', 'payments');

    expect($debt->installments[0]->status())->toBe(InstallmentStatus::Paid)
        ->and($debt->installments[1]->remainingMinor())->toBe(80_000)
        ->and($debt->installments[1]->status())->toBe(InstallmentStatus::PartiallyPaid)
        ->and($debt->status())->toBe(DebtStatus::PartiallyPaid)
        ->and($debt->paid()->getMinorAmount()->toInt())->toBe(320_000)
        ->and($debt->remaining()->getMinorAmount()->toInt())->toBe(880_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(880_000)
        ->and(ledgerBalance($this->workspace, $this->nbe))->toBe(-880_000);
});

it('refuses paying more than what is left', function () {
    expect(fn () => payDebt($this->debt, '12000.01', $this->nbe))->toThrow(ValidationException::class)
        ->and(DebtPayment::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('deletes a payment by reversing it and gives the amounts back to the installments', function () {
    payDebt($this->debt, '2000', $this->nbe);
    $payment = payDebt($this->debt, '1200', $this->nbe, '2026-10-01');

    app(DeleteDebtPayment::class)->handle($payment, $this->workspace->owner);
    $debt = $this->debt->refresh()->load('installments', 'payments');

    expect($debt->installments[1]->paid_principal_minor)->toBe(0)
        ->and($debt->remaining()->getMinorAmount()->toInt())->toBe(1_000_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(1_000_000)
        ->and(JournalEntry::query()->withoutGlobalScopes()->where('kind', EntryKind::Reversal)->count())->toBe(1)
        ->and($payment->refresh()->trashed())->toBeTrue();
});

it('pays a debt I owe out of an account, interest to interest expense', function () {
    $loan = lend(
        $this->workspace,
        $this->ahmed,
        '1200',
        $this->nbe,
        direction: DebtDirection::IOwe,
        installments: 12,
        interest: InterestTerms::rate(12, RatePeriod::Yearly, InterestMethod::Simple),
    );
    $interest = $loan->installments[0]->interest_minor;

    payDebt($loan, '110', $this->nbe);

    expect($interest)->toBe(1_200)
        ->and(ledgerBalance($this->workspace, 'payables', $this->ahmed))->toBe(-120_000 + 9_800)
        ->and(ledgerBalance($this->workspace, 'interest_expense'))->toBe(1_200);
});

it('records a retried payment once', function () {
    payDebt($this->debt, '500', $this->nbe, clientRequestId: '6a3f1f5e-4a3b-4e8f-8a2a-2f5c1a0e9b11');
    payDebt($this->debt, '500', $this->nbe, clientRequestId: '6a3f1f5e-4a3b-4e8f-8a2a-2f5c1a0e9b11');

    expect(DebtPayment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(1_150_000);
});

it('refuses a payment dated in a closed month and leaves nothing behind', function () {
    app(LedgerPoster::class)->periodFor($this->workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);

    expect(fn () => payDebt($this->debt, '2000', $this->nbe, '2026-09-05'))->toThrow(PeriodClosed::class)
        ->and(DebtPayment::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($this->debt->refresh()->installments[0]->paid_principal_minor)->toBe(0);
});
