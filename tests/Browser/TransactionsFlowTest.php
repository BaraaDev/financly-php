<?php

use App\Enums\TransactionKind;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('10000')->create(['name' => 'NBE']);
});

it('records an expense from the dashboard in a few steps', function () {
    signedInVisit($this->workspace, 'dashboard')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->type('#transaction-amount', '1250')
        ->click('button:has-text("البقالة")')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تم حفظ المصروف')
        ->assertNoJavascriptErrors();

    expect(Transaction::query()->withoutGlobalScopes()->sole()->amount_minor)->toBe(125_000);
});

it('shows the implied rate for a transfer between currencies', function () {
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('48.50', '2026-10-30')->create();
    $usd = MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->withOpeningBalance('500')->openedOn('2026-10-30')->create(['name' => 'USD']);

    signedInVisit($this->workspace, 'accounts.index')
        ->click('button:has-text("تحويل بين الحسابات")')
        ->assertVisible('#dialog-transaction-form-title')
        ->select('#transaction-account', $usd->ulid)
        ->type('#transaction-amount', '100')
        ->select('#transaction-to-account', $this->nbe->ulid)
        ->type('#transaction-to-amount', '4850')
        ->assertSee('السعر الضمني 48.5')
        ->click('button:has-text("حفظ التحويل")')
        ->assertSee('تم حفظ التحويل')
        ->assertNoJavascriptErrors();
});

it('asks for a missing rate without losing the form', function () {
    $usd = MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->create(['name' => 'USD']);

    signedInVisit($this->workspace, 'transactions.index')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->click('label:has-text("دخل")')
        ->select('#transaction-account', $usd->ulid)
        ->type('#transaction-amount', '180')
        ->click('button:has-text("العمل الحر")')
        ->click('button:has-text("حفظ الدخل")')
        ->assertSee('لا يوجد سعر USD مقابل EGP')
        ->assertValue('#transaction-amount', '180')
        ->type('#rateValue', '48.50')
        ->click('button:has-text("حفظ السعر والمتابعة")')
        ->assertSee('تم حفظ الدخل')
        ->assertNoJavascriptErrors();
});

it('confirms before deleting and then leaves the transaction out of the list', function () {
    $expense = record($this->nbe, TransactionKind::Expense, '1240', category($this->workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');

    signedInVisit($this->workspace, 'transactions.show', ['transaction' => $expense->ulid])
        ->click('button[wire\:click="confirmDelete"]')
        ->click('#dialog-delete-transaction-title ~ div button[wire\:click="delete"]')
        ->assertPathEndsWith('/transactions')
        ->assertDontSee('سوبر ماركت')
        ->assertNoJavascriptErrors();
});

it('filters, searches and offers the export of the current view', function () {
    record($this->nbe, TransactionKind::Expense, '1240', category($this->workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($this->nbe, TransactionKind::Expense, '860', category($this->workspace, 'restaurants'), '2026-10-29', description: 'مطعم');
    record($this->nbe, TransactionKind::Income, '1000', category($this->workspace, 'freelance'), '2026-10-28', description: 'تصميم');

    signedInVisit($this->workspace, 'transactions.index')
        ->assertSee('مطعم')
        ->click('button[wire\:click="setKind(\'expense\')"]')
        ->assertDontSee('تصميم')
        ->type('#transactions-search', 'سوبر')
        ->assertDontSee('مطعم')
        ->assertSee('سوبر ماركت')
        ->assertAttributeContains('a:has-text("تصدير")', 'href', 'kind=expense')
        ->assertNoJavascriptErrors();
});

it('shows the conflict card when another tab saved first', function () {
    $expense = record($this->nbe, TransactionKind::Expense, '650', category($this->workspace, 'groceries'), '2026-10-30', description: 'خضار');

    $first = signedInVisit($this->workspace, 'transactions.show', ['transaction' => $expense->ulid])
        ->click('button[wire\:click="edit"]')
        ->assertValue('#transaction-amount', '650.00');

    signedInVisit($this->workspace, 'transactions.show', ['transaction' => $expense->ulid])
        ->click('button[wire\:click="edit"]')
        ->clear('#transaction-amount')
        ->type('#transaction-amount', '700')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تم تعديل المعاملة');

    $first->clear('#transaction-amount')
        ->type('#transaction-amount', '800')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تعارض في التعديل')
        ->click('button:has-text("عرض النسخة الأحدث")')
        ->assertValue('#transaction-amount', '700.00')
        ->assertNoJavascriptErrors();
});

it('finds a category of the extended chart by its name and files the expense on its account', function () {
    $workspace = Workspace::factory()->business()->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create(['name' => 'CIB']);

    signedInVisit($workspace, 'transactions.index')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->type('#transaction-amount', '4000')
        ->assertSee('المشتريات')
        ->type('category_search', 'إيجارات')
        ->assertDontSee('المشتريات')
        ->click('button:has-text("إيجارات")')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تم حفظ المصروف')
        ->assertNoJavascriptErrors();

    expect(Transaction::query()->withoutGlobalScopes()->sole()->category()->withoutGlobalScopes()->sole()->ledgerAccount()->withoutGlobalScopes()->sole()->code)->toBe('5701');
});

it('keeps the category chips and their search inside the form on a phone', function () {
    $workspace = Workspace::factory()->business()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();

    $page = signedInVisit($workspace, 'accounts.index')->resize(390, 844)
        ->click('button[aria-label="معاملة جديدة"]')
        ->assertVisible('#dialog-transaction-form-title');

    $widerThanTheForm = $page->script('(() => { const row = document.querySelector("[x-ref=categories]"); return Math.round(row.closest("fieldset").getBoundingClientRect().width - row.closest("form").getBoundingClientRect().width); })()');

    expect($widerThanTheForm)->toEqual(0);
});
