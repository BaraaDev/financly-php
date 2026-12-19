<?php

use App\Enums\LedgerAccountType;
use App\Ledger\ChartOfAccounts\SubAccounts;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

it('gives every workspace type the e-wallet, savings and credit card groups', function (string $type) {
    $workspace = Workspace::factory()->{$type}()->create();

    expect(ledgerAccount($workspace, 'e_wallets'))->code->toBe('1130')->type->toBe(LedgerAccountType::Asset)->is_postable->toBeFalse()
        ->and(ledgerAccount($workspace, 'savings'))->code->toBe('1140')->type->toBe(LedgerAccountType::Asset)
        ->and(ledgerAccount($workspace, 'credit_cards'))->code->toBe('2150')->type->toBe(LedgerAccountType::Liability)->is_postable->toBeFalse();
})->with(['personal', 'family', 'business']);

it('backfills the groups once for workspaces created before them', function () {
    $workspace = Workspace::factory()->personal()->create();
    DB::table('ledger_accounts')->where('workspace_id', $workspace->id)->whereIn('system_key', ['e_wallets', 'savings', 'credit_cards'])->delete();

    $migration = require database_path('migrations/2026_10_30_140125_add_money_account_groups_to_ledger_accounts.php');
    $migration->up();
    $migration->up();

    expect(LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereIn('system_key', ['e_wallets', 'savings', 'credit_cards'])->count())->toBe(3)
        ->and(ledgerAccount($workspace, 'credit_cards')->parent->code)->toBe('2000');
});

it('numbers sub-accounts per parent without gaps', function () {
    $workspace = Workspace::factory()->personal()->create();
    $bank = ledgerAccount($workspace, 'bank');

    $codes = collect(range(1, 10))->map(fn (int $index) => SubAccounts::create($bank, "بنك {$index}", "Bank {$index}", 'EGP')->code);

    expect($codes->first())->toBe('1120-001')
        ->and($codes->last())->toBe('1120-010')
        ->and(SubAccounts::create(ledgerAccount($workspace, 'transport'), 'وقود', 'Fuel', digits: 2)->code)->toBe('5400-01')
        ->and(LedgerAccount::query()->withoutGlobalScopes()->where('code', '1120-001')->sole())
        ->parent_id->toBe($bank->id)
        ->currency->toBe('EGP')
        ->is_postable->toBeTrue();
});
