<?php

use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-28 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create();
});

it('creates a recurring rule from the form', function () {
    signedInVisit($this->workspace, 'transactions.index')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->type('#transaction-amount', '1450')
        ->click('button:has-text("السكن والفواتير")')
        ->check('input[wire\:model\.live="form.repeat"]')
        ->assertVisible('#form\.repeat_frequency')
        ->click('button:has-text("حفظ المصروف")')
        ->assertSee('تم حفظ المصروف')
        ->assertSee('المعاملات المتكررة')
        ->assertNoJavascriptErrors();

    expect(RecurringRule::query()->withoutGlobalScopes()->sole()->next_due_on->toDateString())->toBe('2026-11-28');
});

it('approves, skips and pauses from the panel', function () {
    RecurringRule::factory()->forAccount($this->nbe)->confirmFirst()->monthly(28, '2026-10')->create();
    $paused = RecurringRule::factory()->forAccount($this->nbe)->create();
    $this->artisan('financly:run-recurring')->assertSuccessful();
    $waiting = RecurringOccurrence::query()->withoutGlobalScopes()->waiting()->sole();

    signedInVisit($this->workspace, 'transactions.index')
        ->assertSee('مستحقة 28 أكتوبر')
        ->click('button[wire\:click="approve('.$waiting->id.')"]')
        ->assertDontSee('مستحقة 28 أكتوبر')
        ->click('button[wire\:click="pause(\''.$paused->ulid.'\')"]')
        ->assertSee('متوقفة')
        ->assertNoJavascriptErrors();

    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);
});
