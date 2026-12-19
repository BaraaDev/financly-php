<?php

use App\Models\Workspace;

it('switches between Arabic right-to-left and English left-to-right', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'accounts.index')
        ->assertScript('document.documentElement.dir', 'rtl')
        ->assertSee('الحسابات المالية')
        ->click('aside.lg\\:block form button[lang="en"]')
        ->assertScript('document.documentElement.dir', 'ltr')
        ->assertSee('Accounts')
        ->click('aside.lg\\:block form button[lang="ar"]')
        ->assertScript('document.documentElement.dir', 'rtl')
        ->assertNoJavascriptErrors();
});
