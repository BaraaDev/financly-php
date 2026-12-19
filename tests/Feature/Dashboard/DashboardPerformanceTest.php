<?php

use App\Enums\Side;
use App\Livewire\Transactions\Index;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\DashboardFigures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * SC-006: 100,000 transactions. Run with: php artisan test --group=slow
 */
it('opens the dashboard and the first transactions page in under two seconds with 100,000 transactions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $workspace = Workspace::factory()->personal()->create();
    $accounts = MoneyAccount::factory()->for($workspace)->bank()->count(5)->create();
    $categories = DB::table('categories')->where('workspace_id', $workspace->id)->get(['id', 'kind', 'ledger_account_id']);
    $now = now();
    $days = 300;

    foreach (array_chunk(range(1, 100_000), 2_000) as $chunk) {
        $entries = [];
        $transactions = [];

        foreach ($chunk as $number) {
            $category = $categories[$number % $categories->count()];
            $date = CarbonImmutable::parse('2026-10-30')->subDays($number % $days)->toDateString();
            $entries[] = [
                'ulid' => (string) str()->ulid(), 'workspace_id' => $workspace->id, 'number' => $number,
                'posted_on' => $date, 'description' => 'T'.$number, 'kind' => 'auto', 'created_at' => $now, 'updated_at' => $now,
            ];
            $transactions[$number] = [
                'ulid' => (string) str()->ulid(), 'workspace_id' => $workspace->id, 'kind' => $category->kind, 'occurred_on' => $date,
                'amount_minor' => 10_000, 'currency' => 'EGP', 'money_account_id' => $accounts[$number % 5]->id, 'category_id' => $category->id,
                'description' => 'معاملة '.$number, 'rate' => '1', 'base_amount_minor' => 10_000, 'base_currency' => 'EGP',
                'version' => 1, 'attachments_count' => 0, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        DB::table('journal_entries')->insert($entries);
        $ids = DB::table('journal_entries')->where('workspace_id', $workspace->id)->whereIn('number', $chunk)->pluck('id', 'number');

        $lines = [];
        foreach ($chunk as $number) {
            $category = $categories[$number % $categories->count()];
            $money = $accounts[$number % 5]->ledger_account_id;
            $income = $category->kind === 'income';
            foreach ([[$income ? $money : $category->ledger_account_id, Side::Debit], [$income ? $category->ledger_account_id : $money, Side::Credit]] as [$account, $side]) {
                $lines[] = [
                    'journal_entry_id' => $ids[$number], 'workspace_id' => $workspace->id, 'ledger_account_id' => $account, 'side' => $side->value,
                    'amount_minor' => 10_000, 'currency' => 'EGP', 'rate' => '1', 'base_amount_minor' => 10_000, 'base_currency' => 'EGP',
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            $transactions[$number]['journal_entry_id'] = $ids[$number];
        }

        DB::table('journal_lines')->insert($lines);
        DB::table('transactions')->insert(array_values($transactions));
    }

    expect(DB::table('transactions')->where('workspace_id', $workspace->id)->count())->toBe(100_000);

    enterAs($workspace, $workspace->owner);

    $started = microtime(true);
    $figures = DashboardFigures::for($workspace, CarbonImmutable::parse('2026-10-01'));
    expect(microtime(true) - $started)->toBeLessThan(2.0)
        ->and($figures['income']['value']->isPositive())->toBeTrue();

    DB::enableQueryLog();
    $started = microtime(true);
    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertOk()->assertSee('عرض 25 من');
    expect(microtime(true) - $started)->toBeLessThan(2.0)
        ->and(count(DB::getQueryLog()))->toBeLessThan(40);
})->group('slow');
