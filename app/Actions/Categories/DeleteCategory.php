<?php

namespace App\Actions\Categories;

use App\Exceptions\HasHistory;
use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class DeleteCategory
{
    /**
     * Only categories that were never used can be deleted; others are archived instead (FR-015).
     */
    public function handle(Category $category): void
    {
        $ledgerAccount = $category->ledgerAccount()->withoutGlobalScope('workspace')->sole();
        $used = $ledgerAccount->hasLines()
            || Transaction::query()->withoutGlobalScopes()->where('category_id', $category->id)->exists()
            || $category->children()->exists()
            || $category->system_key !== null;

        if ($used) {
            throw new HasHistory(__('categories.errors.has_history'));
        }

        DB::transaction(function () use ($category, $ledgerAccount): void {
            $category->delete();
            $ledgerAccount->delete();
        });
    }
}
