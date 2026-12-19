<?php

namespace App\Support\Finance;

use App\Enums\LedgerAccountType;
use App\Models\Category;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\Transaction;
use App\Models\Workspace;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every dashboard number, read from the ledger, for the web page and the API alike (FR-025, FR-026, specs/004 research R7).
 */
class DashboardFigures
{
    /**
     * @return array{
     *     month: CarbonImmutable,
     *     as_of: CarbonImmutable,
     *     base_currency: string,
     *     net_worth: array{value: Money, change_this_month: Money, excludes_missing_rate: Collection<int, AccountBalance>},
     *     available: array{value: Money, accounts: int, currencies: int, excluded: Collection<int, AccountBalance>},
     *     income: array{value: Money, previous: Money, change_percent: ?int},
     *     expenses: array{value: Money, previous: Money, change_percent: ?int},
     *     chart: list<array{month: CarbonImmutable, income: Money, expenses: Money}>,
     *     month_net: Money,
     *     savings_rate_percent: ?string,
     *     average_expenses_6m: Money,
     *     top_categories: list<array{category: Category, value: Money}>,
     *     accounts: Collection<int, AccountBalance>,
     *     latest_transactions: Collection<int, Transaction>,
     *     has_accounts: bool,
     *     coming_soon: list<string>
     * }
     */
    public static function for(Workspace $workspace, CarbonImmutable $month): array
    {
        $month = $month->startOfMonth()->startOfDay();
        $today = Clock::today();
        $asOf = $month->endOfMonth()->startOfDay()->min($today);
        $currency = $workspace->base_currency;

        $calculator = AccountBalances::for($workspace, $asOf);
        $balances = $calculator->all();
        $active = $balances->reject(fn (AccountBalance $balance): bool => $balance->account->isArchived());

        $movements = self::categoryMovements($workspace, $month->subMonths(5)->startOfMonth(), $month->endOfMonth());
        $chart = self::pointsPerMonth($workspace, $movements, $month->subMonths(5), $month);
        $current = $chart[5];
        $previous = $chart[4];

        $net = $current['income']->minus($current['expenses']);
        $sixMonthExpenses = array_reduce($chart, fn (Money $sum, array $point): Money => $sum->plus($point['expenses']), Money::zero($currency));

        $netWorth = self::netWorth($workspace, $asOf, $balances);
        $previousNetWorth = self::netWorth($workspace, $month->subDay(), AccountBalances::for($workspace, $month->subDay())->of($balances->map(fn (AccountBalance $balance): MoneyAccount => $balance->account)));

        return [
            'month' => $month,
            'as_of' => $asOf,
            'base_currency' => $currency,
            'net_worth' => [
                'value' => $netWorth,
                'change_this_month' => $netWorth->minus($previousNetWorth),
                'excludes_missing_rate' => $balances->filter(fn (AccountBalance $balance): bool => $balance->rateMissing())->values(),
            ],
            'available' => $calculator->available($balances),
            'income' => [
                'value' => $current['income'],
                'previous' => $previous['income'],
                'change_percent' => self::changePercent($current['income'], $previous['income']),
            ],
            'expenses' => [
                'value' => $current['expenses'],
                'previous' => $previous['expenses'],
                'change_percent' => self::changePercent($current['expenses'], $previous['expenses']),
            ],
            'chart' => $chart,
            'month_net' => $net,
            'savings_rate_percent' => $current['income']->isPositive()
                ? (string) $net->getAmount()->multipliedBy(100)->dividedBy($current['income']->getAmount(), 1, RoundingMode::HalfEven)
                : null,
            'average_expenses_6m' => $sixMonthExpenses->dividedBy(6, RoundingMode::HalfEven),
            'top_categories' => self::topCategoriesFrom($workspace, $movements->where('month', $month->format('Y-m'))),
            'accounts' => $active->values(),
            'latest_transactions' => self::latestTransactions($workspace, $asOf, $balances),
            'has_accounts' => $balances->isNotEmpty(),
            'coming_soon' => ['debts', 'budget', 'goals'],
        ];
    }

    /**
     * Occurrences of recurring transactions waiting for approval, oldest first.
     *
     * @return Collection<int, RecurringOccurrence>
     */
    public static function waitingOccurrences(Workspace $workspace): Collection
    {
        return RecurringOccurrence::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->waiting()
            ->with('rule')
            ->orderBy('due_on')
            ->get();
    }

    /**
     * The latest twenty transactions, their accounts taken from the balances already read.
     *
     * @param  Collection<int, AccountBalance>  $balances  keyed by money account id
     * @return Collection<int, Transaction>
     */
    private static function latestTransactions(Workspace $workspace, CarbonImmutable $asOf, Collection $balances): Collection
    {
        return Transaction::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->with('category')
            ->whereDate('occurred_on', '<=', $asOf->toDateString())
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->each(function (Transaction $transaction) use ($balances): void {
                $transaction->setRelation('moneyAccount', $balances->get($transaction->money_account_id)?->account);
                $transaction->setRelation('toMoneyAccount', $balances->get($transaction->to_money_account_id)?->account);
            });
    }

    /**
     * Ledger assets minus liabilities, plus today's value of foreign accounts over their recorded value (research R2).
     *
     * @param  Collection<int, AccountBalance>  $balances
     */
    public static function netWorth(Workspace $workspace, CarbonImmutable $asOf, Collection $balances): Money
    {
        $minor = (int) JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_lines.workspace_id', $workspace->id)
            ->whereIn('ledger_accounts.type', [LedgerAccountType::Asset->value, LedgerAccountType::Liability->value])
            ->whereDate('journal_entries.posted_on', '<=', $asOf->toDateString())
            ->sum(DB::raw("case when journal_lines.side = 'debit' then journal_lines.base_amount_minor else -journal_lines.base_amount_minor end"));

        return $balances->reduce(
            fn (Money $sum, AccountBalance $balance): Money => $sum->plus($balance->unrealizedDifference() ?? Money::zero($workspace->base_currency)),
            Money::ofMinor($minor, $workspace->base_currency),
        );
    }

    /**
     * Income and spending per month from the category accounts of the ledger. Transfers never touch these accounts.
     *
     * @return list<array{month: CarbonImmutable, income: Money, expenses: Money}>
     */
    public static function monthlyIncomeAndExpenses(Workspace $workspace, CarbonImmutable $first, CarbonImmutable $last): array
    {
        return self::pointsPerMonth($workspace, self::categoryMovements($workspace, $first->startOfMonth(), $last->endOfMonth()), $first, $last);
    }

    /**
     * @param  Collection<int, object{month: string, ledger_account_id: int, type: string, net: int}>  $movements
     * @return list<array{month: CarbonImmutable, income: Money, expenses: Money}>
     */
    private static function pointsPerMonth(Workspace $workspace, Collection $movements, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $rows = $movements->groupBy('month');
        $points = [];

        for ($month = $first->startOfMonth(); $month->lte($last); $month = $month->addMonth()) {
            $movements = $rows->get($month->format('Y-m'), collect());

            $points[] = [
                'month' => $month,
                'income' => Money::ofMinor((int) -$movements->where('type', LedgerAccountType::Income->value)->sum('net'), $workspace->base_currency),
                'expenses' => Money::ofMinor((int) $movements->where('type', LedgerAccountType::Expense->value)->sum('net'), $workspace->base_currency),
            ];
        }

        return $points;
    }

    /**
     * The five main categories with the most spending in the month; sub-categories roll up (FR-016).
     *
     * @return list<array{category: Category, value: Money}>
     */
    public static function topCategories(Workspace $workspace, CarbonImmutable $month): array
    {
        return self::topCategoriesFrom($workspace, self::categoryMovements($workspace, $month->startOfMonth(), $month->endOfMonth()));
    }

    /**
     * @param  Collection<int, object{month: string, ledger_account_id: int, type: string, net: int}>  $movements  one month's movements
     * @return list<array{category: Category, value: Money}>
     */
    private static function topCategoriesFrom(Workspace $workspace, Collection $movements): array
    {
        $byAccount = $movements
            ->where('type', LedgerAccountType::Expense->value)
            ->pluck('net', 'ledger_account_id');

        $categories = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->get()->keyBy('id');

        return $categories
            ->filter(fn (Category $category): bool => $byAccount->has($category->ledger_account_id))
            ->groupBy(fn (Category $category): int => $category->rootId())
            ->map(fn (Collection $group, int $rootId): array => [
                'category' => $categories[$rootId],
                'value' => Money::ofMinor((int) $group->sum(fn (Category $category): int => (int) $byAccount[$category->ledger_account_id]), $workspace->base_currency),
            ])
            ->filter(fn (array $row): bool => $row['value']->isPositive())
            ->sortByDesc(fn (array $row): int => $row['value']->getMinorAmount()->toInt())
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * Net debit movement in base minor units per category ledger account and month.
     *
     * @return Collection<int, object{month: string, ledger_account_id: int, type: string, net: int}>
     */
    private static function categoryMovements(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $categoryAccounts = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->select('ledger_account_id');

        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_lines.workspace_id', $workspace->id)
            ->whereIn('journal_lines.ledger_account_id', $categoryAccounts)
            ->whereDate('journal_entries.posted_on', '>=', $from->toDateString())
            ->whereDate('journal_entries.posted_on', '<=', $to->toDateString())
            ->groupByRaw('substr(cast(journal_entries.posted_on as text), 1, 7), journal_lines.ledger_account_id, ledger_accounts.type')
            ->selectRaw("substr(cast(journal_entries.posted_on as text), 1, 7) as month, journal_lines.ledger_account_id, ledger_accounts.type,
                sum(case when journal_lines.side = 'debit' then journal_lines.base_amount_minor else -journal_lines.base_amount_minor end) as net")
            ->toBase()
            ->get();
    }

    private static function changePercent(Money $current, Money $previous): ?int
    {
        if (! $previous->isPositive()) {
            return null;
        }

        return $current->minus($previous)->getAmount()->multipliedBy(100)->dividedBy($previous->getAmount(), 0, RoundingMode::HalfEven)->toInt();
    }
}
