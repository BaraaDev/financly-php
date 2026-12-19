<?php

use App\Models\Workspace;

/**
 * In-app links of the desktop sidebar (the phone menu repeats them).
 */
function sidebarLink(string $path): string
{
    return 'aside.lg\:block nav > a[href$="'.$path.'"]';
}

it('keeps dark mode across in-app navigation and a full reload', function () {
    $workspace = Workspace::factory()->personal()->create();
    $isDark = "document.documentElement.classList.contains('dark')";

    $page = signedInVisit($workspace, 'dashboard', appearance: 'dark')->assertScript($isDark, true);

    foreach (['/transactions', '/accounts', '/parties', '/exchange-rates', '/w/'.$workspace->ulid] as $path) {
        $page->click(sidebarLink($path))->assertPathEndsWith($path === '/w/'.$workspace->ulid ? $workspace->ulid : $path)->assertScript($isDark, true);
    }

    $page->navigate(route('accounts.index', $workspace, absolute: false))->assertScript($isDark, true)->assertNoJavascriptErrors();
});

it('follows the device in system mode', function () {
    $workspace = Workspace::factory()->personal()->create();
    $isDark = "document.documentElement.classList.contains('dark')";

    signedInVisit($workspace, 'dashboard', appearance: 'system')->inDarkMode()
        ->assertScript($isDark, true)
        ->click(sidebarLink('/accounts'))
        ->assertScript($isDark, true);

    signedInVisit($workspace, 'dashboard', appearance: 'system')->assertScript($isDark, false);
});
