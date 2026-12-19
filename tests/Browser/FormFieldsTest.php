<?php

use App\Enums\TransactionKind;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-28 10:00', 'Africa/Cairo'));
});

it('saves the day picked in the calendar', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create();

    signedInVisit($workspace, 'transactions.index')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->type('#transaction-amount', '1450')
        ->click('button:has-text("السكن والفواتير")')
        ->assertSeeIn('#transaction-date + [data-part="trigger"]', '28 أكتوبر 2026')
        ->click('#transaction-date + [data-part="trigger"]')
        ->click('#transaction-date ~ [data-part="panel"] [role="option"][aria-label$=" 20 أكتوبر 2026"]')
        ->assertSeeIn('#transaction-date + [data-part="trigger"]', '20 أكتوبر 2026')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تم حفظ المصروف')
        ->assertNoJavascriptErrors();

    expect(Transaction::query()->withoutGlobalScopes()->sole()->occurred_on->toDateString())->toBe('2026-10-20');
});

it('narrows a long list by search and applies the chosen option', function () {
    $workspace = Workspace::factory()->personal()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create();
    record($account, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-27', description: 'سوبر ماركت');
    record($account, TransactionKind::Expense, '860', category($workspace, 'restaurants'), '2026-10-26', description: 'مطعم');

    signedInVisit($workspace, 'transactions.index')
        ->assertSee('مطعم')
        ->click('#transactions-category + [data-part="trigger"]')
        ->assertSeeIn('#transactions-category ~ [data-part="panel"]', 'المطاعم')
        // Typed with a final «ه»: the search ignores the difference from «ة».
        ->type('#transactions-category ~ [data-part="panel"] [data-part="search"]', 'بقاله')
        ->assertDontSeeIn('#transactions-category ~ [data-part="panel"]', 'المطاعم')
        ->click('#transactions-category ~ [data-part="panel"] [role="option"]:has-text("البقالة")')
        ->assertSeeIn('#transactions-category + [data-part="trigger"]', 'البقالة')
        ->assertDontSee('مطعم')
        ->assertSee('سوبر ماركت')
        ->assertNoJavascriptErrors();
});
