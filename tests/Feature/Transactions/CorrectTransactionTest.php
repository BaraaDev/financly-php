<?php

use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\EntryKind;
use App\Enums\TransactionKind;
use App\Exceptions\StaleTransaction;
use App\Ledger\LedgerPoster;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use App\Support\Finance\TransactionFilters;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

function correct(Transaction $transaction, array $changes = [], ?int $version = null): Transaction
{
    $data = new TransactionData(
        kind: $changes['kind'] ?? $transaction->kind,
        occurredOn: CarbonImmutable::parse($changes['date'] ?? $transaction->occurred_on->toDateString()),
        amount: Money::of($changes['amount'] ?? $transaction->amount->getAmount(), $transaction->currency),
        moneyAccount: $transaction->moneyAccount,
        category: $changes['category'] ?? $transaction->category,
        description: $transaction->description,
    );

    return app(CorrectTransaction::class)->handle($transaction, $data, $version ?? $transaction->version, $transaction->workspace->owner);
}

it('reverses the original entry and posts the corrected one, keeping all three', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();
    $expense = record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-30');

    $corrected = correct($expense, ['amount' => '1250', 'category' => category($workspace, 'restaurants')]);
    $entries = $corrected->entries()->get();

    expect($entries)->toHaveCount(3)
        ->and($entries->pluck('kind')->all())->toBe([EntryKind::Auto, EntryKind::Reversal, EntryKind::Auto])
        ->and($entries[1]->reverses_id)->toBe($entries[0]->id)
        ->and($entries[1]->posted_on->toDateString())->toBe('2026-10-30')
        ->and($corrected->journal_entry_id)->toBe($entries[2]->id)
        ->and($corrected->version)->toBe(2)
        ->and((string) AccountBalances::for($workspace)->balanceOf($nbe)->balance->getAmount())->toBe('8750.00');

    $trial = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'));

    expect($trial->balanceOf(ledgerAccount($workspace, 'groceries'))->isZero())->toBeTrue()
        ->and((string) $trial->balanceOf(ledgerAccount($workspace, 'restaurants'))->getAmount())->toBe('1250.00');
});

it('refuses an outdated version and changes nothing', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '650', category($workspace, 'groceries'));
    $stale = $expense->replicate()->setRawAttributes($expense->getAttributes());

    correct($expense, ['amount' => '700']);

    expect(fn () => correct($stale, ['amount' => '800'], version: 1))->toThrow(StaleTransaction::class);
    expect((string) $expense->refresh()->amount->getAmount())->toBe('700.00')
        ->and(JournalEntry::query()->count())->toBe(3);
});

it('moves the totals when the date moves to another month', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '500', category($workspace, 'groceries'), '2026-09-28');

    correct($expense, ['date' => '2026-10-02']);
    enterAs($workspace, $workspace->owner);

    expect((string) TransactionFilters::fromArray(['month' => '2026-09'])->summary($workspace)['expenses']->getAmount())->toBe('0.00')
        ->and((string) TransactionFilters::fromArray(['month' => '2026-10'])->summary($workspace)['expenses']->getAmount())->toBe('500.00');
});
