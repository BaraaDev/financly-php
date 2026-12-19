<?php

use App\Actions\Accounts\CreateMoneyAccount;
use App\Enums\EntryKind;
use App\Enums\PeriodStatus;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\LedgerPoster;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

it('creates a bank account with its own ledger sub-account and an opening entry', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    $account = app(CreateMoneyAccount::class)->handle($workspace, [
        'kind' => 'bank', 'name' => 'البنك الأهلي · جاري', 'currency' => 'EGP', 'opening_balance' => '96,420.00', 'opened_on' => '2026-10-01',
    ], $workspace->owner);

    $ledger = $account->ledgerAccount;
    $entry = JournalEntry::query()->with('lines.account')->sole();

    expect($ledger->code)->toBe('1120-001')
        ->and($ledger->currency)->toBe('EGP')
        ->and($ledger->parent->system_key)->toBe('bank')
        ->and($account->opening_balance_minor)->toBe(9_642_000)
        ->and($entry->kind)->toBe(EntryKind::Opening)
        ->and($entry->posted_on->toDateString())->toBe('2026-10-01')
        ->and($entry->source->is($account))->toBeTrue()
        ->and($entry->lines->firstWhere('side.value', 'debit')->account->is($ledger))->toBeTrue()
        ->and($entry->lines->firstWhere('side.value', 'credit')->account->system_key)->toBe('opening_equity');
});

it('posts a card opening balance as money owed', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    $card = app(CreateMoneyAccount::class)->handle($workspace, [
        'kind' => 'card', 'name' => 'بطاقة ائتمان · الأهلي', 'currency' => 'EGP', 'opening_balance' => '2000', 'credit_limit' => '30000', 'payment_day' => 25,
    ]);

    $entry = JournalEntry::query()->with('lines.account')->sole();

    expect($card->ledgerAccount->parent->system_key)->toBe('credit_cards')
        ->and($card->credit_limit_minor)->toBe(3_000_000)
        ->and($card->payment_day)->toBe(25)
        ->and($entry->lines->firstWhere('side.value', 'credit')->account->is($card->ledgerAccount))->toBeTrue()
        ->and($entry->lines->firstWhere('side.value', 'debit')->account->system_key)->toBe('opening_equity');
});

it('posts nothing for a zero opening balance', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    app(CreateMoneyAccount::class)->handle($workspace, ['kind' => 'cash', 'name' => 'نقدي', 'currency' => 'EGP', 'opening_balance' => '0']);

    expect(JournalEntry::query()->count())->toBe(0)->and(MoneyAccount::query()->count())->toBe(1);
});

it('refuses an opening entry in a closed month and leaves no account behind', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);
    app(LedgerPoster::class)->periodFor($workspace, CarbonImmutable::parse('2026-09-15'))->update(['status' => PeriodStatus::Closed]);

    expect(fn () => app(CreateMoneyAccount::class)->handle($workspace, [
        'kind' => 'bank', 'name' => 'CIB', 'currency' => 'EGP', 'opening_balance' => '500', 'opened_on' => '2026-09-15',
    ]))->toThrow(PeriodClosed::class);

    expect(MoneyAccount::query()->count())->toBe(0);
});
