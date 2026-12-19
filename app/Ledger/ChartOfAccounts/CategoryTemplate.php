<?php

namespace App\Ledger\ChartOfAccounts;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Enums\LedgerAccountType;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Workspace;

/**
 * Default categories: one per postable income or expense account of the chart (FR-014, specs/004 data-model).
 */
class CategoryTemplate
{
    /**
     * Ledger accounts that are accounting mechanics, not something a user files money under.
     *
     * @var list<string>
     */
    public const EXCLUDED_KEYS = ['fx_gain_loss', 'cogs', 'sales_returns', 'interest_income', 'interest_expense', 'bad_debts'];

    /**
     * @var array<string, string>
     */
    private const ICONS = [
        'salary' => 'briefcase',
        'freelance' => 'laptop',
        'investment_income' => 'chart',
        'sales' => 'store',
        'housing' => 'home',
        'groceries' => 'bag',
        'restaurants' => 'fork-knife',
        'transport' => 'bus',
        'education' => 'book',
        'health' => 'heart',
        'operating_expenses' => 'briefcase',
    ];

    /**
     * @var list<string>
     */
    private const FIXED_KEYS = ['housing'];

    public static function apply(Workspace $workspace): void
    {
        $accounts = LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereIn('type', [LedgerAccountType::Income, LedgerAccountType::Expense])
            ->where('is_postable', true)
            ->whereNotNull('system_key')
            ->whereNotIn('system_key', self::EXCLUDED_KEYS)
            ->orderBy('code')
            ->get();

        $existing = Category::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->pluck('system_key')
            ->all();

        foreach ($accounts->values() as $position => $account) {
            if (in_array($account->system_key, $existing, true)) {
                continue;
            }

            $kind = $account->type === LedgerAccountType::Income ? CategoryKind::Income : CategoryKind::Expense;

            Category::query()->create([
                'workspace_id' => $workspace->id,
                'kind' => $kind,
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'icon' => self::ICONS[$account->system_key] ?? 'dots',
                'cost_behavior' => $kind === CategoryKind::Expense
                    ? (in_array($account->system_key, self::FIXED_KEYS, true) ? CostBehavior::Fixed : CostBehavior::Variable)
                    : null,
                'ledger_account_id' => $account->id,
                'system_key' => $account->system_key,
                'sort_order' => $position,
            ]);
        }
    }
}
