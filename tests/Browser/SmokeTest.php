<?php

use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DemoSeeder;

/**
 * Every signed-in page in both languages, both appearances, desktop and phone (specs/006 contracts/design-review.md).
 * Screenshots land in tests/Browser/Screenshots for the side-by-side design review.
 */
dataset('pages', [
    'dashboard' => ['personal', 'dashboard', []],
    'transactions' => ['personal', 'transactions.index', []],
    'transaction' => ['personal', 'transactions.show', ['transaction' => 'first']],
    'accounts' => ['personal', 'accounts.index', ['account' => 'first']],
    'categories' => ['personal', 'categories.index', []],
    'first-account' => ['personal', 'onboarding.first-account', []],
    'exchange-rates' => ['personal', 'currencies.rates', []],
    'parties' => ['personal', 'parties.index', []],
    'debts' => ['personal', 'debts.index', []],
    'debt' => ['personal', 'debts.show', ['debt' => 'first']],
    'party-statement' => ['personal', 'parties.statement', ['party' => 'first']],
    'members' => ['family', 'members.index', []],
    'ledger-entries' => ['business', 'ledger.entries', []],
    'trial-balance' => ['business', 'ledger.trial-balance', []],
    'chart-of-accounts' => ['business', 'ledger.accounts', []],
    'periods' => ['business', 'ledger.periods', []],
    'audit' => ['business', 'audit.index', []],
]);

it('renders without errors, sideways scroll or a fallback font', function (string $type, string $route, array $parameters) {
    $this->seed(DemoSeeder::class);
    $owner = User::query()->where('email', 'owner@financly.test')->sole();
    $workspace = Workspace::query()->where('owner_id', $owner->id)->where('type', $type)->sole();

    if (($parameters['transaction'] ?? null) === 'first') {
        $parameters['transaction'] = Transaction::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->latest('id')->value('ulid');
    }

    if (($parameters['account'] ?? null) === 'first') {
        $parameters['account'] = MoneyAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->value('ulid');
    }

    if (($parameters['debt'] ?? null) === 'first') {
        $parameters['debt'] = Debt::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereHas('payments')->value('ulid');
    }

    if (($parameters['party'] ?? null) === 'first') {
        $parameters['party'] = Debt::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereHas('payments')->first()?->party()->withoutGlobalScopes()->value('ulid');
    }

    $name = str_replace('.', '-', $route);

    foreach (['ar', 'en'] as $locale) {
        foreach (['light', 'dark'] as $appearance) {
            $desktop = signedInVisit($workspace, $route, $parameters, $locale, $appearance, $owner)
                ->assertNoJavascriptErrors()
                ->assertScript("document.fonts.ready.then(() => document.fonts.check('16px Almarai'))", true)
                ->screenshot(fullPage: true, filename: "{$name}-{$locale}-{$appearance}-desktop");

            $phone = signedInVisit($workspace, $route, $parameters, $locale, $appearance, $owner)->on()->mobile()
                ->assertNoJavascriptErrors()
                ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
                ->screenshot(fullPage: true, filename: "{$name}-{$locale}-{$appearance}-phone");
        }
    }
})->with('pages');

it('renders the sign-in and registration pages', function () {
    foreach (['/login', '/register'] as $path) {
        visit($path)
            ->assertNoJavascriptErrors()
            ->assertScript("document.fonts.ready.then(() => document.fonts.check('16px Almarai'))", true)
            ->screenshot(fullPage: true, filename: trim($path, '/').'-ar-light-desktop');

        visit($path)->on()->mobile()
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
            ->screenshot(fullPage: true, filename: trim($path, '/').'-ar-light-phone');
    }
});
