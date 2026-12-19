<?php

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

it('starts every workspace with bilingual income and expense categories linked to the chart', function () {
    $workspace = Workspace::factory()->personal()->create();
    $categories = Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->with('ledgerAccount')->get()->keyBy('system_key');

    expect($categories->keys()->all())->toEqualCanonicalizing([
        'salary', 'freelance', 'investment_income', 'other_income',
        'housing', 'groceries', 'restaurants', 'transport', 'education', 'health', 'other_expenses',
    ]);

    expect($categories['salary'])->kind->toBe(CategoryKind::Income)->name_ar->toBe('الراتب')->name_en->toBe('Salary')->cost_behavior->toBeNull()
        ->and($categories['groceries'])->kind->toBe(CategoryKind::Expense)->icon->toBe('bag')->cost_behavior->toBe(CostBehavior::Variable)
        ->and($categories['housing']->cost_behavior)->toBe(CostBehavior::Fixed);

    foreach ($categories as $key => $category) {
        expect($category->ledgerAccount->system_key)->toBe($key);
    }
});

it('never turns accounting mechanics into categories, and adds business categories', function () {
    $workspace = Workspace::factory()->business()->create();
    $keys = Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->pluck('system_key')->all();

    expect($keys)->toContain('sales', 'operating_expenses')
        ->not->toContain('fx_gain_loss')
        ->not->toContain('cogs')
        ->not->toContain('sales_returns');
});

it('backfills workspaces created before categories existed', function () {
    $workspace = Workspace::factory()->family()->create();
    DB::table('categories')->where('workspace_id', $workspace->id)->delete();

    $migration = require database_path('migrations/2026_10_30_140216_create_default_categories_for_existing_workspaces.php');
    $migration->up();
    $migration->up();

    expect(Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->count())->toBe(11);
});
