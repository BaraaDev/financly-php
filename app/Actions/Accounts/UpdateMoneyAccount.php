<?php

namespace App\Actions\Accounts;

use App\Models\MoneyAccount;
use Illuminate\Support\Facades\DB;

class UpdateMoneyAccount
{
    /**
     * Rename an account or change its display settings. Kind, currency and opening balance never change (FR-003).
     *
     * @param  array{name: string, institution?: ?string, low_balance?: ?string, credit_limit?: ?string, payment_day?: ?int}  $data
     */
    public function handle(MoneyAccount $account, array $data): MoneyAccount
    {
        return DB::transaction(function () use ($account, $data): MoneyAccount {
            $isCard = $account->kind->isLiability();

            $account->update([
                'name' => $data['name'],
                'institution' => $data['institution'] ?? null,
                'low_balance_minor' => $isCard ? null : CreateMoneyAccount::minor($data['low_balance'] ?? null, $account->currency),
                'credit_limit_minor' => $isCard ? CreateMoneyAccount::minor($data['credit_limit'] ?? null, $account->currency) : null,
                'payment_day' => $isCard ? ($data['payment_day'] ?? null) : null,
            ]);

            $account->ledgerAccount()->withoutGlobalScope('workspace')->sole()->update([
                'name_ar' => $data['name'],
                'name_en' => $data['name'],
            ]);

            return $account;
        });
    }
}
