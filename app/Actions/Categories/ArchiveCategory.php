<?php

namespace App\Actions\Categories;

use App\Actions\Recurring\ManageRule;
use App\Models\Category;
use App\Models\LedgerAccount;
use Illuminate\Support\Facades\DB;

class ArchiveCategory
{
    /**
     * Archived categories cannot be picked for new entries but stay on past ones (US6-AS2). Sub-categories follow their main one.
     */
    public function handle(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $categories = Category::query()->withoutGlobalScope('workspace')
                ->where(fn ($query) => $query->whereKey($category->id)->orWhere('parent_id', $category->id))
                ->whereNull('archived_at')
                ->get();

            foreach ($categories as $archived) {
                $archived->update(['archived_at' => now()]);
                ManageRule::pauseRulesUsing('category', $archived->ulid, 'category_archived');
            }

            LedgerAccount::query()->withoutGlobalScope('workspace')
                ->whereIn('id', $categories->pluck('ledger_account_id'))
                ->each(fn (LedgerAccount $account) => $account->update(['archived_at' => now()]));
        });
    }
}
