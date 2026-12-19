<?php

use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('reads each balance from the ledger in the account currency', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'groceries'), egp('1250')),
        PostingLine::credit($nbe->ledgerAccount, egp('1250')),
    ], '2026-10-20');

    $balance = AccountBalances::for($workspace)->balanceOf($nbe);
    $trial = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-30'));

    expect((string) $balance->balance->getAmount())->toBe('8750.00')
        ->and($balance->balance->isEqualTo($trial->balanceOf($nbe->ledgerAccount)))->toBeTrue()
        ->and($balance->lastActivityOn->toDateString())->toBe('2026-10-20');
});

it('leaves future-dated movements out until their date', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'housing'), egp('3000')),
        PostingLine::credit($nbe->ledgerAccount, egp('3000')),
    ], '2026-11-05');

    expect((string) AccountBalances::for($workspace)->balanceOf($nbe)->balance->getAmount())->toBe('10000.00')
        ->and((string) AccountBalances::for($workspace, CarbonImmutable::parse('2026-11-05'))->balanceOf($nbe)->balance->getAmount())->toBe('7000.00');
});

it('values a foreign account at the latest rate on or before today, with the rate date', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-01')->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-28')->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->create();

    $balance = AccountBalances::for($workspace)->balanceOf($usd);

    expect((string) $balance->balance->getAmount())->toBe('1200.00')
        ->and((string) $balance->recordedBaseValue->getAmount())->toBe('58200.00')
        ->and((string) $balance->currentBaseValue->getAmount())->toBe('57204.00')
        ->and($balance->rate->effectiveOn->toDateString())->toBe('2026-10-28')
        ->and((string) $balance->unrealizedDifference()->getAmount())->toBe('-996.00');
});

it('marks a foreign account without any rate as missing and leaves it out of available', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    $calculator = AccountBalances::for($workspace);
    $balances = $calculator->all();

    $available = $calculator->available($balances);

    expect($balances[$usd->id]->rateMissing())->toBeTrue()
        ->and((string) $available['value']->getAmount())->toBe('10000.00')
        ->and($available['accounts'])->toBe(2)
        ->and($available['currencies'])->toBe(2)
        ->and($available['excluded']->sole()->account->is($usd))->toBeTrue();
});

it('adds active accounts in the base currency and never counts cards or archived accounts as available', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-30')->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('96420')->create();
    MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->openedOn('2026-10-30')->create();
    MoneyAccount::factory()->for($workspace)->card()->withOpeningBalance('2000')->create();
    MoneyAccount::factory()->for($workspace)->cash()->withOpeningBalance('500')->archived()->create();
    $calculator = AccountBalances::for($workspace);

    $available = $calculator->available($calculator->all());

    expect((string) $available['value']->getAmount())->toBe('153624.00')
        ->and($available['accounts'])->toBe(2);
});

it('flags accounts below their low-balance level, but never cards', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->lowBalance('5000')->withOpeningBalance('4000')->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->lowBalance('5000')->withOpeningBalance('6000')->create();
    $card = MoneyAccount::factory()->for($workspace)->card()->withOpeningBalance('3000')->create();
    $balances = AccountBalances::for($workspace)->all();

    expect($balances[$nbe->id]->isBelowLowBalance())->toBeTrue()
        ->and($balances[$cib->id]->isBelowLowBalance())->toBeFalse()
        ->and($balances[$card->id]->isBelowLowBalance())->toBeFalse()
        ->and((string) $balances[$card->id]->balance->getAmount())->toBe('-3000.00');
});

it('gives the balance at the end of each of the last six weeks', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->openedOn('2026-09-01')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'groceries'), egp('1000')),
        PostingLine::credit($nbe->ledgerAccount, egp('1000')),
    ], '2026-10-27');

    $weeks = AccountBalances::for($workspace)->weeklyBalances($nbe);

    expect($weeks)->toHaveCount(6)
        ->and((string) $weeks[0]['balance']->getAmount())->toBe('10000.00')
        ->and($weeks[4]['ends_on']->toDateString())->toBe('2026-10-23')
        ->and((string) $weeks[5]['balance']->getAmount())->toBe('9000.00');
});
