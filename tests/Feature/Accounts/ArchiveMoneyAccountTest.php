<?php

use App\Actions\Accounts\ArchiveMoneyAccount;
use App\Actions\Accounts\DeleteMoneyAccount;
use App\Actions\Accounts\RestoreMoneyAccount;
use App\Exceptions\HasHistory;
use App\Exceptions\NonZeroBalance;
use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\PostingLine;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;

it('takes an archived account out of the active list and the available total, keeps its history, and restores it', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('500')->create();
    MoneyAccount::factory()->for($workspace)->cash()->withOpeningBalance('100')->create();

    app(ArchiveMoneyAccount::class)->handle($nbe, confirmNonZero: true);
    $calculator = AccountBalances::for($workspace);

    expect(MoneyAccount::query()->active()->count())->toBe(1)
        ->and((string) $calculator->available($calculator->all())['value']->getAmount())->toBe('100.00')
        ->and($nbe->ledgerAccount->refresh()->isArchived())->toBeTrue()
        ->and(JournalEntry::query()->count())->toBe(2);

    app(RestoreMoneyAccount::class)->handle($nbe);

    expect(MoneyAccount::query()->active()->count())->toBe(2)
        ->and($nbe->ledgerAccount->refresh()->isArchived())->toBeFalse();
});

it('asks for confirmation before archiving an account that still holds money', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('500')->create();
    $empty = MoneyAccount::factory()->for($workspace)->cash()->create();

    expect(fn () => app(ArchiveMoneyAccount::class)->handle($nbe))->toThrow(NonZeroBalance::class);

    app(ArchiveMoneyAccount::class)->handle($empty);

    expect($empty->refresh()->isArchived())->toBeTrue()->and($nbe->refresh()->isArchived())->toBeFalse();
});

it('refuses new postings to an archived account', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->archived()->create();
    $nbe->ledgerAccount->update(['archived_at' => now()]);

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'groceries'), egp('50')),
        PostingLine::credit($nbe->ledgerAccount->refresh(), egp('50')),
    ]))->toThrow(InvalidPostingAccount::class);
});

it('deletes only accounts that never had a movement', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);
    $used = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('500')->create();
    $unused = MoneyAccount::factory()->for($workspace)->cash()->create();
    $ledgerId = $unused->ledger_account_id;

    expect(fn () => app(DeleteMoneyAccount::class)->handle($used))->toThrow(HasHistory::class);

    app(DeleteMoneyAccount::class)->handle($unused);

    expect(MoneyAccount::query()->find($unused->id))->toBeNull()
        ->and(LedgerAccount::query()->find($ledgerId))->toBeNull()
        ->and(MoneyAccount::query()->find($used->id))->not->toBeNull();
});
