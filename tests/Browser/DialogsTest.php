<?php

use App\Enums\TransactionKind;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;

it('opens the add-account dialog, saves, and shows the new account', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'accounts.index')
        ->assertSee('الحسابات المالية')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->assertVisible('#dialog-account-form-title')
        ->type('#form\.name', 'البنك الأهلي · جاري')
        ->type('#form\.opening_balance', '1000')
        ->click('حفظ الحساب')
        ->assertSee('البنك الأهلي · جاري')
        ->assertMissing('#dialog-account-form-title')
        ->assertNoJavascriptErrors();

    expect(MoneyAccount::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('closes dialogs with cancel and with Escape', function () {
    $workspace = Workspace::factory()->personal()->create();

    signedInVisit($workspace, 'accounts.index')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->assertVisible('#dialog-account-form-title')
        ->click('#dialog-account-form-title ~ form button[type="button"]')
        ->assertMissing('#dialog-account-form-title')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->assertVisible('#dialog-account-form-title')
        ->keys('#form\.name', 'Escape')
        ->assertMissing('#dialog-account-form-title')
        ->assertNoJavascriptErrors();
});

it('opens the new-transaction dialog from the dashboard', function () {
    $workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($workspace)->bank()->create();

    signedInVisit($workspace, 'dashboard')
        ->click(':nth-match(button:has-text("معاملة جديدة"), 1)')
        ->assertVisible('#dialog-transaction-form-title')
        ->assertNoJavascriptErrors();
});

it('opens the archive-account and delete-transaction confirmations', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('500')->create(['name' => 'NBE']);
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'), description: 'سوبر ماركت');

    signedInVisit($workspace, 'accounts.index', ['account' => $nbe->ulid])
        ->click('button[wire\:click^="confirmArchive"]')
        ->assertVisible('#dialog-archive-account-title')
        ->assertSee('أرشفة «NBE»؟')
        ->assertNoJavascriptErrors();

    signedInVisit($workspace, 'transactions.show', ['transaction' => $expense->ulid])
        ->click('button[wire\:click="confirmDelete"]')
        ->assertVisible('#dialog-delete-transaction-title')
        ->assertSee('بتاريخ المعاملة')
        ->assertNoJavascriptErrors();
});

it('opens the category, party, invite and manual-entry dialogs', function () {
    $family = Workspace::factory()->family()->create();
    Category::factory()->subOf(category($family, 'transport'))->create(['name_ar' => 'وقود']);

    signedInVisit($family, 'categories.index')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->assertVisible('#dialog-category-title')
        ->assertNoJavascriptErrors();

    signedInVisit($family, 'parties.index')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->assertVisible('#dialog-party-title')
        ->assertNoJavascriptErrors();

    signedInVisit($family, 'members.index')
        ->click('button[x-on\:click*="\'invite\'"]')
        ->assertVisible('#dialog-invite-title')
        ->assertNoJavascriptErrors();

    $business = Workspace::factory()->business()->create();
    Party::factory()->for($business)->create();

    signedInVisit($business, 'ledger.entries')
        ->click('button[x-on\:click*="\'manual-entry\'"]')
        ->assertVisible('#dialog-manual-entry-title')
        ->assertNoJavascriptErrors();
});
