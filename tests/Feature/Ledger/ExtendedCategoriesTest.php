<?php

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Enums\TransactionKind;
use App\Ledger\ChartOfAccounts\ExtendedCategories;
use App\Ledger\LedgerPoster;
use App\Livewire\Ledger\ChartOfAccounts;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

function extendedAccount(Workspace $workspace, string $code): LedgerAccount
{
    return LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('code', $code)->sole();
}

function categoryOfAccount(Workspace $workspace, string $code): ?Category
{
    return Category::query()->withoutGlobalScopes()
        ->where('workspace_id', $workspace->id)
        ->where('ledger_account_id', extendedAccount($workspace, $code)->id)
        ->first();
}

function categoryCount(Workspace $workspace): int
{
    return Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->count();
}

it('starts a new business with a main category for each group and a sub-category for each account under it', function () {
    $workspace = Workspace::factory()->business()->create();
    $administrative = categoryOfAccount($workspace, '5700-01');
    $services = categoryOfAccount($workspace, '4600-01');

    expect(ExtendedCategories::missing($workspace))->toBe(0)
        ->and($administrative)
        ->kind->toBe(CategoryKind::Expense)
        ->parent_id->toBeNull()
        ->name_ar->toBe('المصروفات العمومية والإدارية')
        ->name_en->toBe('General and administrative expenses')
        ->and(extendedAccount($workspace, '5700-01'))
        ->parent_id->toBe(extendedAccount($workspace, '5700')->id)
        ->is_postable->toBeTrue()
        ->and(categoryOfAccount($workspace, '5701'))
        ->parent_id->toBe($administrative->id)
        ->name_ar->toBe('إيجارات')
        ->name_en->toBe('Rent')
        ->cost_behavior->toBe(CostBehavior::Fixed)
        ->and(categoryOfAccount($workspace, '5704'))
        ->icon->toBe('phone')
        ->cost_behavior->toBe(CostBehavior::Variable)
        ->and(categoryOfAccount($workspace, '4610'))
        ->kind->toBe(CategoryKind::Income)
        ->parent_id->toBe($services->id)
        ->cost_behavior->toBeNull();
});

it('keeps accounting mechanics out of the categories', function () {
    $workspace = Workspace::factory()->business()->create();
    $linkedCodes = Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->with('ledgerAccount')->get()->pluck('ledgerAccount.code');

    expect($linkedCodes->intersect(ExtendedCategories::EXCLUDED_CODES)->all())->toBe([])
        ->and($linkedCodes->filter(fn (string $code): bool => str_starts_with($code, '5080'))->all())->toBe([]);
});

it('links only the accounts that have no category when applied again', function () {
    $workspace = Workspace::factory()->business()->create();
    categoryOfAccount($workspace, '5701')->delete();
    $categories = categoryCount($workspace);

    expect(ExtendedCategories::missing($workspace))->toBe(1)
        ->and(ExtendedCategories::apply($workspace))->toBe(1)
        ->and(categoryOfAccount($workspace, '5701')->parent_id)->toBe(categoryOfAccount($workspace, '5700-01')->id)
        ->and(categoryCount($workspace))->toBe($categories + 1)
        ->and(ExtendedCategories::apply($workspace))->toBe(0);
});

it('leaves an archived account without a category', function () {
    $workspace = Workspace::factory()->business()->create();
    categoryOfAccount($workspace, '5701')->delete();
    extendedAccount($workspace, '5701')->update(['archived_at' => now()]);

    expect(ExtendedCategories::missing($workspace))->toBe(0)
        ->and(ExtendedCategories::apply($workspace))->toBe(0)
        ->and(categoryOfAccount($workspace, '5701'))->toBeNull();
});

it('posts a transaction filed under a linked category to its account', function () {
    $workspace = Workspace::factory()->business()->create();
    $bank = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('10000')->create();

    record($bank, TransactionKind::Expense, '4000', categoryOfAccount($workspace, '5701'), '2026-10-30');
    record($bank, TransactionKind::Expense, '150', categoryOfAccount($workspace, '5700-01'), '2026-10-30');
    $balances = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'));

    expect((string) $balances->balanceOf(extendedAccount($workspace, '5701'))->getAmount())->toBe('4000.00')
        ->and((string) $balances->balanceOf(extendedAccount($workspace, '5700-01'))->getAmount())->toBe('150.00');
});

it('gives no extended categories to a workspace that is not a business', function (string $type) {
    $workspace = Workspace::factory()->{$type}()->create();

    expect(ExtendedCategories::missing($workspace))->toBe(0)
        ->and(ExtendedCategories::apply($workspace))->toBe(0)
        ->and(categoryCount($workspace))->toBe(11);
})->with(['personal', 'family']);

it('offers linking on the chart screen to a business whose extended accounts have no categories', function () {
    $workspace = Workspace::factory()->business()->create();
    Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('system_key')->delete();
    LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('code', 'like', '%-01')->delete();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->assertSee(__('ledger_ui.link_extended_categories'))
        ->call('installExtendedChart')
        ->assertDontSee(__('ledger_ui.link_extended_categories'));

    expect(ExtendedCategories::missing($workspace))->toBe(0)
        ->and(categoryOfAccount($workspace, '5701')->parent->ledgerAccount->parent_id)->toBe(extendedAccount($workspace, '5700')->id);
});

it('refuses to delete an account that backs a category from the chart', function () {
    $workspace = Workspace::factory()->business()->create();
    $rent = extendedAccount($workspace, '5701');
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->call('delete', $rent->id)
        ->assertHasErrors('account');

    expect($rent->fresh())->not->toBeNull();
});
