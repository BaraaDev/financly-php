<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the e-wallet, savings and credit card groups (specs/004 research R1) to workspaces created before them.
 */
return new class extends Migration
{
    /**
     * @var list<array{code: string, key: string, type: string, ar: string, en: string, parent: string}>
     */
    private array $groups = [
        ['code' => '1130', 'key' => 'e_wallets', 'type' => 'asset', 'ar' => 'المحافظ الإلكترونية', 'en' => 'E-wallets', 'parent' => '1100'],
        ['code' => '1140', 'key' => 'savings', 'type' => 'asset', 'ar' => 'الادخار', 'en' => 'Savings', 'parent' => '1100'],
        ['code' => '2150', 'key' => 'credit_cards', 'type' => 'liability', 'ar' => 'البطاقات الائتمانية', 'en' => 'Credit cards', 'parent' => '2000'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            foreach ($this->groups as $group) {
                $exists = DB::table('ledger_accounts')
                    ->where('workspace_id', $workspaceId)
                    ->where(fn ($query) => $query->where('system_key', $group['key'])->orWhere('code', $group['code']))
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('ledger_accounts')->insert([
                    'workspace_id' => $workspaceId,
                    'code' => $group['code'],
                    'name_ar' => $group['ar'],
                    'name_en' => $group['en'],
                    'type' => $group['type'],
                    'parent_id' => DB::table('ledger_accounts')->where('workspace_id', $workspaceId)->where('code', $group['parent'])->value('id'),
                    'system_key' => $group['key'],
                    'is_postable' => false,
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
        $groupIds = DB::table('ledger_accounts')->whereIn('system_key', array_column($this->groups, 'key'))->pluck('id');
        $withChildren = DB::table('ledger_accounts')->whereIn('parent_id', $groupIds)->pluck('parent_id');

        DB::table('ledger_accounts')->whereIn('id', $groupIds->diff($withChildren))->delete();
    }
};
