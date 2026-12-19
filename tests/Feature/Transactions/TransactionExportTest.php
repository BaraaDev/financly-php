<?php

use App\Enums\TransactionKind;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;

it('exports the filtered rows as CSV with Arabic text preserved', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'البنك الأهلي']);
    record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($nbe, TransactionKind::Expense, '860', category($workspace, 'restaurants'), '2026-10-30', description: 'مطعم');
    record($nbe, TransactionKind::Income, '1000', category($workspace, 'freelance'), '2026-09-30', description: 'سبتمبر');

    $response = $this->actingAs($workspace->owner)
        ->get(route('transactions.export', ['workspace' => $workspace, 'from' => '2026-10-01', 'to' => '2026-10-31', 'kind' => 'expense']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($rows[0][0])->toBe('التاريخ')
        ->and($rows)->toHaveCount(3)
        ->and(array_column(array_slice($rows, 1), 2))->toBe(['مطعم', 'سوبر ماركت'])
        ->and($rows[2][7])->toBe('1240.00')
        ->and($rows[2][4])->toBe('البنك الأهلي');
});

it('needs the view permission and membership', function () {
    $workspace = Workspace::factory()->business()->create();
    $officer = Membership::factory()->inWorkspace($workspace)->role('inventory_officer')->create()->user;

    $this->actingAs($officer)->get(route('transactions.export', $workspace))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('transactions.export', $workspace))->assertNotFound();
});
