<?php

namespace App\Actions\Categories;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Ledger\ChartOfAccounts\SubAccounts;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class CreateCategory
{
    /**
     * Add a main or sub-category with its own ledger sub-account, so accounting stays correct unseen (FR-015).
     *
     * @param  array{kind: string, parent?: ?string, name_ar: string, name_en: string, icon?: ?string, cost_behavior?: ?string}  $data
     */
    public function handle(Workspace $workspace, array $data): Category
    {
        return DB::transaction(function () use ($workspace, $data): Category {
            $kind = CategoryKind::from($data['kind']);
            $parent = filled($data['parent'] ?? null)
                ? Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->where('ulid', $data['parent'])->firstOrFail()
                : null;

            $ledgerParent = $parent !== null
                ? $parent->ledgerAccount()->withoutGlobalScope('workspace')->sole()
                : LedgerAccount::query()->withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->whereNull('parent_id')
                    ->where('type', $kind->ledgerType())
                    ->orderBy('code')
                    ->firstOrFail();

            return Category::query()->create([
                'workspace_id' => $workspace->id,
                'kind' => $kind,
                'parent_id' => $parent?->id,
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'icon' => $data['icon'] ?? $parent?->icon ?? 'dots',
                'cost_behavior' => $kind === CategoryKind::Expense ? CostBehavior::tryFrom((string) ($data['cost_behavior'] ?? '')) ?? CostBehavior::Variable : null,
                'ledger_account_id' => SubAccounts::create($ledgerParent, $data['name_ar'], $data['name_en'], digits: 2)->id,
                'sort_order' => Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count(),
            ]);
        });
    }
}
