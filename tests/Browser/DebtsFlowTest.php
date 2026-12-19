<?php

use App\Models\Debt;
use App\Models\DebtFollowUp;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'NBE']);
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
});

it('records a debt with six installments from the list', function () {
    signedInVisit($this->workspace, 'debts.index')
        ->click(':nth-match(button:has-text("مديونية جديدة"), 1)')
        ->assertVisible('#dialog-debt-form-title')
        ->select('#debt-party', $this->ahmed->ulid)
        ->type('#debt-title', 'سلفة شخصية')
        ->type('#debt-amount', '12000')
        ->clear('#debt-count')
        ->type('#debt-count', '6')
        ->assertSee('معاينة الأقساط')
        ->click('button:has-text("حفظ المديونية")')
        ->assertSee('جدول الأقساط')
        ->assertSee('أحمد سامي · سلفة شخصية')
        ->assertNoJavascriptErrors();

    expect(Debt::query()->withoutGlobalScopes()->sole()->installments)->toHaveCount(6);
});

it('records a collection, logs a follow-up and prepares a reminder on the details page', function () {
    $debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6, firstDueOn: '2026-10-05');

    signedInVisit($this->workspace, 'debts.show', ['debt' => $debt])
        ->click('button:has-text("تسجيل تحصيل")')
        ->assertVisible('#dialog-debt-payment-title')
        ->assertValue('#payment-amount', '2,000.00')
        ->click('#dialog-debt-payment-title ~ form button[type="submit"]')
        ->assertSee('تم التسجيل')
        ->click('button:has-text("إضافة متابعة")')
        ->assertVisible('#dialog-debt-follow-up-title')
        ->type('#follow-up-note', 'وعد بالدفع')
        ->click('button:has-text("حفظ المتابعة")')
        ->assertSee('وعد بالدفع')
        ->click('button:has-text("إرسال تذكير")')
        ->assertVisible('#dialog-debt-reminder-title')
        ->assertSee('مشاركة عبر واتساب')
        ->assertNoJavascriptErrors();

    expect(DebtPayment::query()->withoutGlobalScopes()->sole()->amount_minor)->toBe(200_000)
        ->and(DebtFollowUp::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('reschedules and writes off from the details page in English dark mode', function () {
    $debt = lend($this->workspace, $this->ahmed, '8000', $this->nbe, installments: 4, firstDueOn: '2026-10-05');

    signedInVisit($this->workspace, 'debts.show', ['debt' => $debt], 'en', 'dark')
        ->assertScript('document.documentElement.dir', 'ltr')
        ->click('button[x-on\\:click*="open-debt-reschedule"]')
        ->assertVisible('#dialog-debt-reschedule-title')
        ->clear('#reschedule-count')
        ->type('#reschedule-count', '2')
        ->click('#dialog-debt-reschedule-title ~ form button[type="submit"]')
        ->assertSee('Rescheduled')
        ->click('button:has-text("More")')
        ->click('button[wire\\:click="confirm(\'write-off\')"]')
        ->assertVisible('#dialog-debt-write-off-title')
        ->click('#dialog-debt-write-off-title ~ div button:has-text("Write off")')
        ->assertSee('written off')
        ->assertNoJavascriptErrors();

    expect($debt->refresh()->closed_reason)->toBe('written_off');
});

it('opens a party statement', function () {
    lend($this->workspace, $this->ahmed, '1000', $this->nbe);

    signedInVisit($this->workspace, 'parties.statement', ['party' => $this->ahmed])
        ->assertSee('كشف حساب أحمد سامي')
        ->assertSee('الرصيد الختامي')
        ->assertNoJavascriptErrors();
});
