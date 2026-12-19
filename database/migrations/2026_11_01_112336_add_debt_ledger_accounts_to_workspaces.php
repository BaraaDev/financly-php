<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the interest and bad-debt accounts debts post to, for workspaces created before them (specs/007 research R1).
 */
return new class extends Migration
{
    /**
     * @var list<array{code: string, key: string, type: string, ar: string, en: string, parent: string}>
     */
    private array $accounts = [
        ['code' => '4350', 'key' => 'interest_income', 'type' => 'income', 'ar' => 'فوائد دائنة', 'en' => 'Interest income', 'parent' => '4000'],
        ['code' => '5800', 'key' => 'interest_expense', 'type' => 'expense', 'ar' => 'فوائد مدينة', 'en' => 'Interest expense', 'parent' => '5000'],
        ['code' => '5850', 'key' => 'bad_debts', 'type' => 'expense', 'ar' => 'ديون معدومة', 'en' => 'Bad debts', 'parent' => '5000'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            foreach ($this->accounts as $account) {
                $accounts = DB::table('ledger_accounts')->where('workspace_id', $workspaceId);

                if ((clone $accounts)->where('system_key', $account['key'])->exists()) {
                    continue;
                }

                $code = $account['code'];

                while ((clone $accounts)->where('code', $code)->exists()) {
                    $code .= '1';
                }

                DB::table('ledger_accounts')->insert([
                    'workspace_id' => $workspaceId,
                    'code' => $code,
                    'name_ar' => $account['ar'],
                    'name_en' => $account['en'],
                    'type' => $account['type'],
                    'parent_id' => (clone $accounts)->where('code', $account['parent'])->value('id'),
                    'system_key' => $account['key'],
                    'is_postable' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $ids = DB::table('ledger_accounts')->whereIn('system_key', array_column($this->accounts, 'key'))->pluck('id');
        $used = DB::table('journal_lines')->whereIn('ledger_account_id', $ids)->distinct()->pluck('ledger_account_id');

        DB::table('ledger_accounts')->whereIn('id', $ids->diff($used))->delete();
    }
};
