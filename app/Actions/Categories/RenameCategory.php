<?php

namespace App\Actions\Categories;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Models\Category;
use Illuminate\Support\Facades\DB;

class RenameCategory
{
    /**
     * Rename a category (and its ledger account, in both languages) or change its icon and fixed/variable flag.
     *
     * @param  array{name_ar: string, name_en: string, icon?: ?string, cost_behavior?: ?string}  $data
     */
    public function handle(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $category->update([
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'icon' => $data['icon'] ?? $category->icon,
                'cost_behavior' => $category->kind === CategoryKind::Expense
                    ? CostBehavior::tryFrom((string) ($data['cost_behavior'] ?? '')) ?? $category->cost_behavior
                    : null,
            ]);

            $category->ledgerAccount()->withoutGlobalScope('workspace')->sole()->update([
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
            ]);

            return $category;
        });
    }
}
