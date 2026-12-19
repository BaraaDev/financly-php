<?php

use App\Models\Workspace;

it('opens every accounting screen without script errors', function () {
    $workspace = Workspace::factory()->business()->create();

    foreach (['ledger.entries' => 'القيود', 'ledger.trial-balance' => 'ميزان المراجعة', 'ledger.accounts' => 'شجرة الحسابات', 'ledger.periods' => 'الفترات المالية'] as $route => $title) {
        signedInVisit($workspace, $route)->assertSee($title)->assertNoJavascriptErrors();
    }
});

it('folds a group and finds an account by its name in the chart of accounts', function () {
    $workspace = Workspace::factory()->business()->create();

    signedInVisit($workspace, 'ledger.accounts')
        ->assertSee('أراضي')
        ->click('[aria-label="فتح أو طي الأصول الثابتة"]')
        ->assertDontSee('أراضي')
        ->type('account_search', 'إيجارات')
        ->assertSee('إيرادات إيجارات')
        ->assertDontSee('النقدية والبنوك')
        ->assertNoJavascriptErrors();
});
