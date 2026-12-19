<?php

use App\Livewire\Debts\Index;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * SC-006: the debts screen opens in under 2 s with 2,000 debts and 20,000 installments.
 * Rows are inserted in bulk (no ledger entries): only the screen's queries are measured.
 */
it('opens the debts screen quickly with 2,000 debts and 20,000 installments', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
    $workspace = Workspace::factory()->personal()->create();
    $parties = Party::factory()->for($workspace)->count(50)->create()->modelKeys();
    $now = now();

    foreach (array_chunk(range(1, 2000), 250) as $chunk) {
        DB::table('debts')->insert(array_map(fn (int $index): array => [
            'ulid' => strtolower((string) Str::ulid()),
            'workspace_id' => $workspace->id,
            'direction' => $index % 3 === 0 ? 'i_owe' : 'owed_to_me',
            'party_id' => $parties[$index % 50],
            'title' => "Debt {$index}",
            'principal_minor' => 1_000_000,
            'currency' => 'EGP',
            'started_on' => '2026-01-01',
            'origin' => 'existing_balance',
            'interest_model' => 'none',
            'frequency' => 'monthly',
            'created_at' => $now,
            'updated_at' => $now,
        ], $chunk));
    }

    foreach (DB::table('debts')->where('workspace_id', $workspace->id)->pluck('id')->chunk(100) as $ids) {
        $rows = [];

        foreach ($ids as $id) {
            foreach (range(1, 10) as $sequence) {
                $rows[] = [
                    'debt_id' => $id,
                    'sequence' => $sequence,
                    'due_on' => CarbonImmutable::parse('2026-06-01')->addMonths($sequence - 1)->toDateString(),
                    'principal_minor' => 100_000,
                    'paid_principal_minor' => $sequence <= 3 ? 100_000 : 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('debt_installments')->insert($rows);
    }

    enterAs($workspace, $workspace->owner);
    DB::enableQueryLog();
    $started = microtime(true);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertOk();

    $seconds = microtime(true) - $started;

    expect(DB::table('debt_installments')->count())->toBe(20_000)
        ->and($seconds)->toBeLessThan(2.0)
        ->and(count(DB::getQueryLog()))->toBeLessThan(30);
})->group('slow');
