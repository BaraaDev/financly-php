<?php

use App\Models\MoneyAccount;
use App\Models\Workspace;

it('previews the starting net worth, then creates the first account', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'onboarding.first-account')
        ->type('#form\.name', 'البنك الأهلي · جاري')
        ->type('#form\.opening_balance', '96420')
        ->assertSee('96,420')
        ->click('button:has-text("متابعة")')
        ->assertPathEndsWith($workspace->ulid)
        ->assertSee('96,420')
        ->assertNoJavascriptErrors();

    expect(MoneyAccount::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('skips to the dashboard', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'onboarding.first-account')
        ->click('button[wire\:click="skip"]')
        ->assertPathEndsWith($workspace->ulid)
        ->assertSee('أضف أول حساب')
        ->assertNoJavascriptErrors();
});
