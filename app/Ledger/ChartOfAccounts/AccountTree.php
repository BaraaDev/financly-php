<?php

namespace App\Ledger\ChartOfAccounts;

use App\Enums\Side;
use App\Ledger\TrialBalance;
use App\Models\LedgerAccount;
use Illuminate\Support\Collection;

/**
 * The chart of accounts laid out as a tree: every account under its parent, siblings by code,
 * each with its own balance plus the balances of the accounts below it.
 */
class AccountTree
{
    /**
     * @param  Collection<int, LedgerAccount>  $accounts
     * @return list<array{account: LedgerAccount, depth: int, ancestors: list<int>, has_children: bool, balance_minor: int}>
     */
    public static function rows(Collection $accounts, TrialBalance $balances): array
    {
        $ownBalances = [];

        foreach ($balances->rows as $row) {
            $minor = $row['debit_minor'] - $row['credit_minor'];
            $ownBalances[$row['account']->id] = $row['account']->type->normalSide() === Side::Debit ? $minor : -$minor;
        }

        $ids = $accounts->pluck('id')->flip();
        $children = $accounts
            ->sortBy('code', SORT_STRING)
            ->groupBy(fn (LedgerAccount $account): int => $ids->has($account->parent_id) ? $account->parent_id : 0);

        $rows = [];
        self::walk($children, 0, [], $ownBalances, $rows);

        return $rows;
    }

    /**
     * Appends the accounts under one parent, each before its own children, and returns their total balance.
     *
     * @param  Collection<int, Collection<int, LedgerAccount>>  $children
     * @param  list<int>  $ancestors
     * @param  array<int, int>  $ownBalances
     * @param  array<int, array{account: LedgerAccount, depth: int, ancestors: list<int>, has_children: bool, balance_minor: int}|null>  $rows
     */
    private static function walk(Collection $children, int $parentId, array $ancestors, array $ownBalances, array &$rows): int
    {
        $total = 0;

        foreach ($children->get($parentId, []) as $account) {
            $index = count($rows);
            $rows[] = null;

            $balance = ($ownBalances[$account->id] ?? 0)
                + self::walk($children, $account->id, [...$ancestors, $account->id], $ownBalances, $rows);

            $rows[$index] = [
                'account' => $account,
                'depth' => count($ancestors),
                'ancestors' => $ancestors,
                'has_children' => count($rows) > $index + 1,
                'balance_minor' => $balance,
            ];
            $total += $balance;
        }

        return $total;
    }
}
