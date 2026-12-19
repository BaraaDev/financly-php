<?php

namespace App\Ledger\ChartOfAccounts;

use App\Models\LedgerAccount;
use App\Models\WorkspaceSequence;
use Illuminate\Support\Facades\DB;

/**
 * Creates the postable ledger sub-accounts behind money accounts and categories (specs/004 research R1).
 * Codes are "{parent code}-{n}", numbered without gaps per parent.
 */
class SubAccounts
{
    public static function create(LedgerAccount $parent, string $nameAr, string $nameEn, ?string $currency = null, int $digits = 3): LedgerAccount
    {
        return DB::transaction(function () use ($parent, $nameAr, $nameEn, $currency, $digits): LedgerAccount {
            do {
                $code = $parent->code.'-'.str_pad((string) self::nextNumber($parent), $digits, '0', STR_PAD_LEFT);
            } while (LedgerAccount::query()->withoutGlobalScope('workspace')->where('workspace_id', $parent->workspace_id)->where('code', $code)->exists());

            return LedgerAccount::query()->create([
                'workspace_id' => $parent->workspace_id,
                'code' => $code,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'type' => $parent->type,
                'parent_id' => $parent->id,
                'currency' => $currency,
                'is_postable' => true,
            ]);
        });
    }

    private static function nextNumber(LedgerAccount $parent): int
    {
        $key = 'ledger_code:'.$parent->code;

        WorkspaceSequence::query()->insertOrIgnore([
            'workspace_id' => $parent->workspace_id,
            'key' => $key,
            'next_value' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = WorkspaceSequence::query()
            ->where('workspace_id', $parent->workspace_id)
            ->where('key', $key)
            ->lockForUpdate()
            ->firstOrFail();

        $number = $sequence->next_value;
        $sequence->update(['next_value' => $number + 1]);

        return $number;
    }
}
