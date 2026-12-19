<?php

use App\Enums\EntryKind;
use App\Enums\Side;
use App\Enums\TransactionKind;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Rules\TransactionPostingRule;
use App\Models\ExchangeRate;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\Workspace;

it('debits the account and credits the category for income', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create();

    $transaction = record($cib, TransactionKind::Income, '32000', category($workspace, 'salary'));
    $request = app(TransactionPostingRule::class)->requestFor($transaction);

    expect($request->kind)->toBe(EntryKind::Auto)
        ->and($request->source->is($transaction))->toBeTrue()
        ->and($request->lines[0]->side)->toBe(Side::Debit)
        ->and($request->lines[0]->account->is($cib->ledgerAccount))->toBeTrue()
        ->and($request->lines[1]->side)->toBe(Side::Credit)
        ->and($request->lines[1]->account->system_key)->toBe('salary');
});

it('debits the category with the party and credits the account for an expense', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $party = Party::factory()->for($workspace)->create();

    $transaction = Transaction::factory()->from($nbe)->expense('restaurants')->withParty($party)->amount('860')->create();
    $lines = JournalLine::query()->with('account')->get();

    expect($lines->firstWhere('side', Side::Debit))->party_id->toBe($party->id)
        ->and($lines->firstWhere('side', Side::Debit)->account->system_key)->toBe('restaurants')
        ->and($lines->firstWhere('side', Side::Credit)->ledger_account_id)->toBe($nbe->ledger_account_id)
        ->and($transaction->refresh()->base_amount_minor)->toBe(86_000);
});

it('raises the amount owed on a card for an expense', function () {
    $workspace = Workspace::factory()->personal()->create();
    $card = MoneyAccount::factory()->for($workspace)->card()->create();

    record($card, TransactionKind::Expense, '500', category($workspace, 'groceries'));

    expect(JournalLine::query()->where('ledger_account_id', $card->ledger_account_id)->sole()->side)->toBe(Side::Credit);
});

it('values a foreign expense at its day rate and refuses without one', function () {
    $workspace = Workspace::factory()->personal()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();

    expect(fn () => record($usd, TransactionKind::Income, '180', category($workspace, 'freelance'), '2026-10-25'))->toThrow(MissingExchangeRate::class);

    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-25')->create();
    $transaction = record($usd, TransactionKind::Income, '180', category($workspace, 'freelance'), '2026-10-25');

    expect($transaction->base_amount_minor)->toBe(873_000)->and((string) $transaction->rate)->toBe('48.5000000000');
});

it('moves the same amount between two accounts in the same currency', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();

    record($cib, TransactionKind::Transfer, '5000', to: $nbe);
    $lines = JournalLine::query()->get();

    expect($lines)->toHaveCount(2)
        ->and($lines->firstWhere('side', Side::Debit)->ledger_account_id)->toBe($nbe->ledger_account_id)
        ->and($lines->firstWhere('side', Side::Credit)->ledger_account_id)->toBe($cib->ledger_account_id)
        ->and($lines->pluck('base_amount_minor')->unique()->all())->toBe([500_000]);
});

it('keeps both entered amounts when dollars arrive in the base currency, with no rate lookup', function () {
    $workspace = Workspace::factory()->personal()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();

    $transfer = record($usd, TransactionKind::Transfer, '100', to: $nbe, toAmount: '4850');
    $lines = JournalLine::query()->get();

    expect($lines->firstWhere('currency', 'USD'))->amount_minor->toBe(10_000)->base_amount_minor->toBe(485_000)
        ->and($lines->firstWhere('currency', 'EGP'))->amount_minor->toBe(485_000)->base_amount_minor->toBe(485_000)
        ->and((string) $transfer->impliedRate())->toBe('48.5000');
});

it('keeps both entered amounts when the base currency is sent abroad', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();

    record($nbe, TransactionKind::Transfer, '4900', to: $usd, toAmount: '100');

    expect(JournalLine::query()->pluck('base_amount_minor')->unique()->all())->toBe([490_000]);
});

it('uses the day rate of the sent currency when neither side is the base currency', function () {
    $workspace = Workspace::factory()->personal()->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    $sar = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('SAR')->create();

    expect(fn () => record($usd, TransactionKind::Transfer, '100', to: $sar, toAmount: '375'))->toThrow(MissingExchangeRate::class);

    ExchangeRate::factory()->for($workspace)->usdToEgp('48.00', '2026-10-15')->create();
    record($usd, TransactionKind::Transfer, '100', to: $sar, toAmount: '375');

    expect(JournalLine::query()->pluck('base_amount_minor')->unique()->all())->toBe([480_000]);
});
