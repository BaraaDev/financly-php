<?php

use App\Enums\TransactionKind;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

it('switches month, filters the latest transactions, and shows chart values on focus', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create();
    record($cib, TransactionKind::Income, '41200', category($workspace, 'salary'), '2026-10-28', description: 'راتب أكتوبر');
    record($cib, TransactionKind::Income, '38900', category($workspace, 'salary'), '2026-09-28', description: 'راتب سبتمبر');
    record($cib, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-29', description: 'سوبر ماركت');

    signedInVisit($workspace, 'dashboard')
        ->assertSee('+41,200')
        ->click('button[wire\:click="$set(\'latestKind\', \'income\')"]')
        ->assertDontSee('سوبر ماركت')
        ->select('#dashboard-month', '2026-09')
        ->assertQueryStringHas('month', '2026-09')
        ->assertSee('+38,900')
        ->assertNoJavascriptErrors();
});

it('links the empty state to the first-account step', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'dashboard')
        ->click('a:has-text("إضافة حساب")')
        ->assertPathEndsWith('/welcome/first-account')
        ->assertNoJavascriptErrors();
});
