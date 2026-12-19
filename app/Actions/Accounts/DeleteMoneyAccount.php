<?php

namespace App\Actions\Accounts;

use App\Exceptions\HasHistory;
use App\Models\MoneyAccount;
use Illuminate\Support\Facades\DB;

class DeleteMoneyAccount
{
    /**
     * Only an account that never had a movement can be deleted; anything else is archived (FR-003).
     */
    public function handle(MoneyAccount $account): void
    {
        $ledgerAccount = $account->ledgerAccount()->withoutGlobalScope('workspace')->sole();

        if ($ledgerAccount->hasLines()) {
            throw new HasHistory(__('accounts.errors.has_history'));
        }

        DB::transaction(function () use ($account, $ledgerAccount): void {
            $account->delete();
            $ledgerAccount->delete();
        });
    }
}
