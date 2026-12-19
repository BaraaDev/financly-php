<?php

namespace App\Actions\Accounts;

use App\Actions\Recurring\ManageRule;
use App\Exceptions\NonZeroBalance;
use App\Models\MoneyAccount;
use App\Support\Finance\AccountBalances;
use Illuminate\Support\Facades\DB;

class ArchiveMoneyAccount
{
    /**
     * Take an account out of the active list. Its ledger account is archived too, so nothing new can be posted to it (FR-003).
     * Recurring rules that use it pause and say why (FR-024).
     */
    public function handle(MoneyAccount $account, bool $confirmNonZero = false): void
    {
        $balance = AccountBalances::for($account->workspace)->balanceOf($account)->balance;

        if (! $balance->isZero() && ! $confirmNonZero) {
            throw new NonZeroBalance($balance);
        }

        DB::transaction(function () use ($account): void {
            $account->update(['archived_at' => now()]);
            $account->ledgerAccount()->withoutGlobalScope('workspace')->sole()->update(['archived_at' => now()]);
            ManageRule::pauseRulesUsing('money_account', $account->ulid, 'account_archived');
        });
    }
}
