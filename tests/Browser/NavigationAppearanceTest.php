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

it('keeps the sidebar in place between pages and moves the current link', function () {
    $workspace = Workspace::factory()->personal()->create();
    $current = "[...document.querySelectorAll('aside.lg\\\\:block nav > a[aria-current=page]')].map((link) => new URL(link.href).pathname)";

    $page = signedInVisit($workspace, 'dashboard');
    $page->script("document.querySelector('aside.lg\\\\:block').dataset.kept = 'yes'");

    $page->click(sidebarLink('/transactions'))
        ->assertPathEndsWith('/transactions')
        ->assertScript("document.querySelector('aside.lg\\\\:block').dataset.kept", 'yes')
        ->assertScript($current, ['/w/'.$workspace->ulid.'/transactions'])
        ->click(sidebarLink('/w/'.$workspace->ulid))
        ->assertScript("document.querySelector('aside.lg\\\\:block').dataset.kept", 'yes')
        ->assertScript($current, ['/w/'.$workspace->ulid])
        ->assertNoJavascriptErrors();
});

it('shows a page fetched early only when nothing changed since', function () {
    $workspace = Workspace::factory()->personal()->create();

    $page = signedInVisit($workspace, 'dashboard');
    $page->script('window.samePage = true');
    $page->hover(sidebarLink('/parties'))->wait(0.5)
        ->click(sidebarLink('/parties'))
        ->assertPathEndsWith('/parties')
        ->assertScript('window.samePage === true', true);

    $page->hover(sidebarLink('/accounts'))->wait(0.5);
    $page->script('Livewire.all()[0].$wire.$refresh()');
    $page->wait(0.5)
        ->click(sidebarLink('/accounts'))
        ->assertPathEndsWith('/accounts')
        ->assertScript('window.samePage === undefined', true)
        ->assertNoJavascriptErrors();
});
