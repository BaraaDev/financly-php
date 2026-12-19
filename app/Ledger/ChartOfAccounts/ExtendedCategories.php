<?php

namespace App\Ledger\ChartOfAccounts;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Enums\LedgerAccountType;
use App\Enums\WorkspaceType;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Transaction categories for the extended business chart, so a payment filed under "Rent" lands on the rent account.
 * Each income or expense group of the extended chart becomes a main category, and each account under it a sub-category
 * backed by that account. A group takes no entries itself, so its main category gets a "general" account under the group.
 * An account that already has a category is left alone, so linking again only adds what is missing.
 */
class ExtendedCategories
{
    /**
     * Accounts that are accounting mechanics (contra accounts, depreciation, provisions, disposals, prior years),
     * not something a business files a payment under.
     *
     * @var list<string>
     */
    public const EXCLUDED_CODES = [
        '4520', '4720', '4730', '4750',
        '5032', '5080', '5082', '5083', '5084', '5085', '5086', '5087', '5088', '5094', '5095', '5096',
    ];

    /**
     * Icons by account code: a group's icon is also the icon of the accounts under it that have none of their own.
     *
     * @var array<string, string>
     */
    private const ICONS = [
        '4600' => 'laptop',
        '4700' => 'chart',
        '5030' => 'bag',
        '5060' => 'store',
        '5066' => 'gift',
        '5070' => 'briefcase',
        '5090' => 'book',
        '5700' => 'home',
        '5704' => 'phone',
        '5716' => 'fuel',
    ];

    /**
     * Expenses that do not move with sales: basic pay and its insurance, rent, subscriptions, insurance and security.
     *
     * @var list<string>
     */
    private const FIXED_CODES = ['5071', '5072', '5075', '5076', '5701', '5711', '5712', '5713'];

    /**
     * How many accounts linking would give a category.
     */
    public static function missing(Workspace $workspace): int
    {
        return array_sum(array_map(fn (array $group): int => count($group['accounts']), self::pending($workspace)));
    }

    /**
     * Give a category to every extended account that has none, and say how many accounts were linked.
     */
    public static function apply(Workspace $workspace): int
    {
        return DB::transaction(function () use ($workspace): int {
            $sortOrder = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count();
            $linked = 0;

            foreach (self::pending($workspace) as $group) {
                $definition = $group['definition'];
                $kind = $definition['type'] === LedgerAccountType::Income ? CategoryKind::Income : CategoryKind::Expense;
                $icon = self::ICONS[$definition['code']] ?? 'dots';

                $main = $group['main'] ?? Category::query()->create([
                    'workspace_id' => $workspace->id,
                    'kind' => $kind,
                    'name_ar' => $definition['ar'],
                    'name_en' => $definition['en'],
                    'icon' => $icon,
                    'cost_behavior' => $kind === CategoryKind::Expense ? CostBehavior::Variable : null,
                    'ledger_account_id' => SubAccounts::create($group['account'], $definition['ar'].' — عام', $definition['en'].' — general', digits: 2)->id,
                    'sort_order' => $sortOrder++,
                ]);

                foreach ($group['accounts'] as $account) {
                    Category::query()->create([
                        'workspace_id' => $workspace->id,
                        'kind' => $kind,
                        'parent_id' => $main->id,
                        'name_ar' => $account->name_ar,
                        'name_en' => $account->name_en,
                        'icon' => self::ICONS[$account->code] ?? $icon,
                        'cost_behavior' => $kind === CategoryKind::Expense
                            ? (in_array($account->code, self::FIXED_CODES, true) ? CostBehavior::Fixed : CostBehavior::Variable)
                            : null,
                        'ledger_account_id' => $account->id,
                        'sort_order' => $sortOrder++,
                    ]);
                    $linked++;
                }
            }

            return $linked;
        });
    }

    /**
     * The groups that have accounts to link, each with its main category when it already has one.
     * An account is skipped when it is archived, or when the business gave its code to an account of another shape.
     *
     * @return list<array{definition: array{code: string, type: LedgerAccountType, ar: string, en: string, parent: string, postable: bool}, account: LedgerAccount, main: ?Category, accounts: list<LedgerAccount>}>
     */
    private static function pending(Workspace $workspace): array
    {
        if ($workspace->type !== WorkspaceType::Business) {
            return [];
        }

        $accounts = LedgerAccount::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('id')->get();
        $categories = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->get()->keyBy('ledger_account_id');
        $byCode = $accounts->keyBy('code');
        $groups = [];

        foreach (ExtendedChart::definitions() as $definition) {
            $account = $byCode->get($definition['code']);

            if (! in_array($definition['type'], [LedgerAccountType::Income, LedgerAccountType::Expense], true)
                || in_array($definition['code'], self::EXCLUDED_CODES, true)
                || $account === null
                || $account->isArchived()
                || $account->is_postable !== $definition['postable']) {
                continue;
            }

            if (! $definition['postable']) {
                $groups[$definition['code']] = [
                    'definition' => $definition,
                    'account' => $account,
                    'main' => $accounts->where('parent_id', $account->id)
                        ->map(fn (LedgerAccount $child): ?Category => $categories->get($child->id))
                        ->first(fn (?Category $category): bool => $category !== null && $category->parent_id === null),
                    'accounts' => [],
                ];
            } elseif (isset($groups[$definition['parent']]) && ! $categories->has($account->id)) {
                $groups[$definition['parent']]['accounts'][] = $account;
            }
        }

        return array_values(array_filter($groups, fn (array $group): bool => $group['accounts'] !== []));
    }
}
