<?php

namespace Database\Factories;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Ledger\ChartOfAccounts\SubAccounts;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state: a new main expense category with its own ledger sub-account.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'kind' => CategoryKind::Expense,
            'parent_id' => null,
            'name_ar' => 'تصنيف '.fake()->unique()->word(),
            'name_en' => ucfirst(fake()->unique()->word()),
            'icon' => 'dots',
            'cost_behavior' => fn (array $attributes) => $this->kindOf($attributes) === CategoryKind::Expense ? CostBehavior::Variable : null,
            'ledger_account_id' => function (array $attributes): int {
                $parent = $attributes['parent_id'] !== null
                    ? Category::query()->withoutGlobalScope('workspace')->findOrFail($attributes['parent_id'])->ledgerAccount()->withoutGlobalScope('workspace')->sole()
                    : LedgerAccount::query()->withoutGlobalScope('workspace')->where('workspace_id', $attributes['workspace_id'])
                        ->where('code', $this->kindOf($attributes) === CategoryKind::Income ? '4000' : '5000')->sole();

                return SubAccounts::create($parent, $attributes['name_ar'], $attributes['name_en'], digits: 2)->id;
            },
        ];
    }

    public function income(): static
    {
        return $this->state(fn (): array => ['kind' => CategoryKind::Income, 'cost_behavior' => null]);
    }

    public function expense(): static
    {
        return $this->state(fn (): array => ['kind' => CategoryKind::Expense]);
    }

    public function fixed(): static
    {
        return $this->state(fn (): array => ['cost_behavior' => CostBehavior::Fixed]);
    }

    public function subOf(Category $parent): static
    {
        return $this->state(fn (): array => [
            'workspace_id' => $parent->workspace_id,
            'kind' => $parent->kind,
            'parent_id' => $parent->id,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function kindOf(array $attributes): CategoryKind
    {
        return $attributes['kind'] instanceof CategoryKind ? $attributes['kind'] : CategoryKind::from($attributes['kind']);
    }
}
