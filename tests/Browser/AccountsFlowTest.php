<?php

use App\Models\MoneyAccount;
use App\Models\Workspace;

it('adds, opens, edits, archives and restores an account', function () {
    $workspace = Workspace::factory()->personal()->create();

    $page = signedInVisit($workspace, 'accounts.index')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->type('#form\.name', 'CIB · ادخار')
        ->type('#form\.opening_balance', '58000')
        ->click('حفظ الحساب')
        ->assertSee('CIB · ادخار')
        ->assertSee('58,000');

    $account = MoneyAccount::query()->withoutGlobalScopes()->sole();

    $page->click('a[href*="account='.$account->ulid.'"]')
        ->assertQueryStringHas('account', $account->ulid)
        ->assertSee('الرصيد الحالي')
        ->click('button[wire\:click^="edit"]')
        ->assertVisible('#dialog-account-form-title')
        ->clear('#form\.name')
        ->type('#form\.name', 'CIB · Savings')
        ->click('حفظ الحساب')
        ->assertSee('CIB · Savings')
        ->click('button[wire\:click^="confirmArchive"]')
        ->click('#dialog-archive-account-title ~ div button[wire\:click="archive"]')
        ->assertDontSee('CIB · Savings')
        ->check('input[wire\:model\.live="archived"]')
        ->assertSee('CIB · Savings')
        ->click('a[href*="account='.$account->ulid.'"]')
        ->click('button[wire\:click^="restore"]')
        ->uncheck('input[wire\:model\.live="archived"]')
        ->assertSee('CIB · Savings')
        ->assertNoJavascriptErrors();

    expect($account->refresh())->name->toBe('CIB · Savings')->isArchived()->toBeFalse();
});
