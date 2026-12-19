<?php

namespace App\Actions\Accounts;

use App\Models\MoneyAccount;
use Illuminate\Support\Facades\DB;

class RestoreMoneyAccount
{
    public function handle(MoneyAccount $account): void
    {
        DB::transaction(function () use ($account): void {
            $account->update(['archived_at' => null]);
            $account->ledgerAccount()->withoutGlobalScope('workspace')->sole()->update(['archived_at' => null]);
        });
    }
}
