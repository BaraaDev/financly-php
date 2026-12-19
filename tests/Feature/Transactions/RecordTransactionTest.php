<?php

use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\TransactionKind;
use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\LedgerPoster;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('records an expense that lowers the balance and lands in its category', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();

    $transaction = record($nbe, TransactionKind::Expense, '1250', category($workspace, 'groceries'), '2026-10-30');

    expect((string) AccountBalances::for($workspace)->balanceOf($nbe)->balance->getAmount())->toBe('8750.00')
        ->and($transaction->journalEntry->source->is($transaction))->toBeTrue()
        ->and($transaction->base_amount_minor)->toBe(125_000)
        ->and($transaction->version)->toBe(1)
        ->and($transaction->description)->toBe('البقالة')
        ->and(app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'))->balanceOf(ledgerAccount($workspace, 'groceries'))->getAmount()->__toString())->toBe('1250.00');
});

it('records a future-dated entry as scheduled, outside today\'s balance', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();

    $transaction = record($nbe, TransactionKind::Expense, '3000', category($workspace, 'housing'), '2026-11-05');

    expect($transaction->isScheduled())->toBeTrue()
        ->and((string) AccountBalances::for($workspace)->balanceOf($nbe)->balance->getAmount())->toBe('10000.00');
});

it('refuses archived accounts and categories', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $groceries = category($workspace, 'groceries');
    $groceries->ledgerAccount->update(['archived_at' => now()]);

    expect(fn () => record($nbe, TransactionKind::Expense, '100', $groceries))->toThrow(InvalidPostingAccount::class);
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('returns the first transaction when the same client request id comes again', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $data = new TransactionData(TransactionKind::Expense, CarbonImmutable::parse('2026-10-30'), Money::of('100', 'EGP'), $nbe, category($workspace, 'groceries'));
    $requestId = 'b3f1c3e2-9a7d-4a6e-8a10-1f2e3d4c5b6a';

    $first = app(RecordTransaction::class)->handle($workspace, $data, $workspace->owner, $requestId);
    $second = app(RecordTransaction::class)->handle($workspace, $data, $workspace->owner, $requestId);

    expect($second->is($first))->toBeTrue()
        ->and($first->wasRecentlyCreated)->toBeTrue()
        ->and($second->wasRecentlyCreated)->toBeFalse()
        ->and(Transaction::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(JournalEntry::query()->withoutGlobalScopes()->count())->toBe(1);
});
