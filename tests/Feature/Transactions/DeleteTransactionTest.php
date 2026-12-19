<?php

use App\Actions\Transactions\DeleteTransaction;
use App\Enums\EntryKind;
use App\Enums\TransactionKind;
use App\Exceptions\StaleTransaction;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('reverses the entry on its own date and hides the transaction', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();
    $expense = record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-20');

    app(DeleteTransaction::class)->handle($expense, 1, $workspace->owner);
    enterAs($workspace, $workspace->owner);

    $entries = JournalEntry::query()->where('source_type', $expense->getMorphClass())->orderBy('number')->get();

    expect(Transaction::query()->count())->toBe(0)
        ->and(Transaction::withTrashed()->sole()->trashed())->toBeTrue()
        ->and($entries->pluck('kind')->all())->toBe([EntryKind::Auto, EntryKind::Reversal])
        ->and($entries[1]->posted_on->toDateString())->toBe('2026-10-20')
        ->and((string) AccountBalances::for($workspace)->balanceOf($nbe)->balance->getAmount())->toBe('10000.00');
});

it('refuses to delete an outdated version', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));

    expect(fn () => app(DeleteTransaction::class)->handle($expense, 3))->toThrow(StaleTransaction::class);
    expect($expense->refresh()->trashed())->toBeFalse();
});
