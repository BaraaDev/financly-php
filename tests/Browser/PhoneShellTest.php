<?php

use App\Models\MoneyAccount;
use App\Models\Workspace;

it('moves to a page from the bottom tabs and marks its tab as the current one', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'dashboard')->resize(390, 844)
        ->assertSeeIn('[data-tab-bar] [aria-current="page"]', 'الرئيسية')
        ->click('[data-tab-bar] a[href$="/transactions"]')
        ->assertPathEndsWith('/transactions')
        ->assertSeeIn('[data-tab-bar] [aria-current="page"]', 'المعاملات')
        ->assertNoJavascriptErrors();
});

it('opens the rest of the menu from the last tab', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'dashboard')->resize(390, 844)
        ->click('[data-tab-bar] button[data-tab]')
        ->assertVisible('[data-menu-sheet] a[href$="/exchange-rates"]')
        ->click('[data-menu-sheet] a[href$="/exchange-rates"]')
        ->assertPathEndsWith('/exchange-rates')
        ->assertAttribute('[data-tab-bar] button[data-tab]', 'aria-current', 'true')
        ->assertNoJavascriptErrors();
});

it('opens the new-transaction dialog from the bottom bar', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();

    signedInVisit($workspace, 'accounts.index')->resize(390, 844)
        ->click('button[aria-label="معاملة جديدة"]')
        ->assertVisible('#dialog-transaction-form-title')
        ->assertNoJavascriptErrors();
});

it('keeps the phone menu in place between pages and closes it on a visit', function () {
    $workspace = Workspace::factory()->personal()->create();

    $page = signedInVisit($workspace, 'dashboard')->resize(390, 844);
    $page->script("document.querySelector('[data-menu-sheet]').dataset.kept = 'yes'");

    $page->click('[data-tab-bar] button[data-tab]')
        ->click('[data-menu-sheet] a[href$="/exchange-rates"]')
        ->assertPathEndsWith('/exchange-rates')
        ->assertMissing('[data-menu-sheet]')
        ->assertScript("document.querySelector('[data-menu-sheet]').dataset.kept", 'yes')
        ->assertAttribute('[data-menu-sheet] a[href$="/exchange-rates"]', 'aria-current', 'page')
        ->click('[data-tab-bar] button[data-tab]')
        ->assertVisible('[data-menu-sheet] a[href$="/exchange-rates"]')
        ->assertNoJavascriptErrors();
});
