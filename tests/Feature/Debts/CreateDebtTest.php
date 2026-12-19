<?php

use App\Actions\Debts\DeleteDebt;
use App\Enums\DebtDirection;
use App\Enums\EntryKind;
use App\Enums\PeriodStatus;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
});

it('lends 12,000 from an account in six installments without changing net worth', function () {
    $debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6);

    expect($debt->installments)->toHaveCount(6)
        ->and($debt->installments->pluck('principal_minor')->unique()->all())->toBe([200_000])
        ->and(ledgerBalance($this->workspace, $this->nbe))->toBe(-1_200_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(1_200_000)
        ->and($debt->journalEntry->kind)->toBe(EntryKind::Auto)
        ->and($debt->remaining()->getMinorAmount()->toInt())->toBe(1_200_000)
        ->and(app(LedgerPoster::class)->trialBalance($this->workspace, CarbonImmutable::parse('2026-12-31'))->isBalanced())->toBeTrue();
});

it('records an existing balance I owe against opening balances without touching any account', function () {
    $debt = lend($this->workspace, $this->ahmed, '5000', direction: DebtDirection::IOwe);

    expect(ledgerBalance($this->workspace, $this->nbe))->toBe(0)
        ->and(ledgerBalance($this->workspace, 'payables', $this->ahmed))->toBe(-500_000)
        ->and(ledgerBalance($this->workspace, 'opening_equity'))->toBe(500_000)
        ->and($debt->journalEntry->kind)->toBe(EntryKind::Opening);
});

it('lends in another currency from an account, keeping both amounts', function () {
    ExchangeRate::factory()->for($this->workspace)->create(['from_currency' => 'USD', 'to_currency' => 'EGP', 'rate' => '48.5', 'effective_on' => '2026-08-01']);

    $debt = lend($this->workspace, $this->ahmed, '100', $this->nbe, currency: 'USD', accountAmount: '4850');

    expect($debt->currency)->toBe('USD')
        ->and(ledgerBalance($this->workspace, $this->nbe))->toBe(-485_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(485_000);
});

it('records a retried request once', function () {
    $first = lend($this->workspace, $this->ahmed, '1000', $this->nbe, clientRequestId: '0b9b8d1c-6f0e-4d7e-9f53-3c4f5f7f4a10');
    $again = lend($this->workspace, $this->ahmed, '1000', $this->nbe, clientRequestId: '0b9b8d1c-6f0e-4d7e-9f53-3c4f5f7f4a10');

    expect($again->id)->toBe($first->id)
        ->and($again->wasRecentlyCreated)->toBeFalse()
        ->and(Debt::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(JournalEntry::query()->withoutGlobalScopes()->where('source_type', $first->getMorphClass())->count())->toBe(1);
});

it('refuses a debt dated in a closed month and leaves nothing behind', function () {
    app(LedgerPoster::class)->periodFor($this->workspace, CarbonImmutable::parse('2026-08-01'))->update(['status' => PeriodStatus::Closed]);

    expect(fn () => lend($this->workspace, $this->ahmed, '1000', $this->nbe))->toThrow(PeriodClosed::class)
        ->and(Debt::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(DebtInstallment::query()->count())->toBe(0);
});

it('deletes a debt without payments by reversing its opening entry, and refuses once paid', function () {
    $unpaid = lend($this->workspace, $this->ahmed, '1000', $this->nbe);
    app(DeleteDebt::class)->handle($unpaid, $this->workspace->owner);

    expect($unpaid->refresh()->trashed())->toBeTrue()
        ->and(ledgerBalance($this->workspace, $this->nbe))->toBe(0)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->ahmed))->toBe(0);

    $paid = lend($this->workspace, $this->ahmed, '1000', $this->nbe);
    payDebt($paid, '100', $this->nbe);

    expect(fn () => app(DeleteDebt::class)->handle($paid))->toThrow(ValidationException::class);
});
