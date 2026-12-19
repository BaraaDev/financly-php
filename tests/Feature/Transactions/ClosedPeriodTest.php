<?php

use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\PeriodStatus;
use App\Enums\TransactionKind;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

it('refuses recording, correcting and deleting in a closed month and leaves nothing half-done', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $groceries = category($workspace, 'groceries');
    $september = record($nbe, TransactionKind::Expense, '100', $groceries, '2026-09-15');
    app(LedgerPoster::class)->periodFor($workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);
    $entries = JournalEntry::query()->withoutGlobalScopes()->count();

    expect(fn () => record($nbe, TransactionKind::Expense, '100', $groceries, '2026-09-20'))
        ->toThrow(PeriodClosed::class, $workspace->owner->name);

    expect(fn () => app(CorrectTransaction::class)->handle(
        $september,
        new TransactionData(TransactionKind::Expense, CarbonImmutable::parse('2026-09-15'), Money::of('150', 'EGP'), $nbe, $groceries),
        1,
    ))->toThrow(PeriodClosed::class);

    expect(fn () => app(DeleteTransaction::class)->handle($september, 1))->toThrow(PeriodClosed::class);

    expect(Transaction::query()->withoutGlobalScopes()->withTrashed()->count())->toBe(1)
        ->and(JournalEntry::query()->withoutGlobalScopes()->count())->toBe($entries)
        ->and($september->refresh())->version->toBe(1)->amount_minor->toBe(10_000)->trashed()->toBeFalse();
});
