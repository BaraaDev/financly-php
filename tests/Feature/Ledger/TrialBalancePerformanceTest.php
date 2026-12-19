<?php

use App\Enums\Side;
use App\Ledger\LedgerPoster;
use App\Livewire\Parties\Index;
use App\Models\Membership;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * SC-007: 50 members and 100,000 journal lines. Run with: php artisan test --group=slow
 */
it('keeps the trial balance and the parties list under two seconds at 100,000 lines', function () {
    $workspace = Workspace::factory()->business()->create();
    Membership::factory()->inWorkspace($workspace)->count(49)->create();
    Party::factory()->for($workspace)->count(500)->create();

    $bank = ledgerAccount($workspace, 'bank')->id;
    $sales = ledgerAccount($workspace, 'sales')->id;
    $now = now();

    foreach (array_chunk(range(1, 50_000), 2_000) as $chunk) {
        $entries = array_map(fn (int $number): array => [
            'ulid' => (string) str()->ulid(), 'workspace_id' => $workspace->id, 'number' => $number,
            'posted_on' => '2026-10-15', 'description' => 'Sale', 'kind' => 'auto', 'created_at' => $now, 'updated_at' => $now,
        ], $chunk);
        DB::table('journal_entries')->insert($entries);

        $ids = DB::table('journal_entries')->where('workspace_id', $workspace->id)->whereIn('number', $chunk)->pluck('id');
        $lines = [];
        foreach ($ids as $id) {
            foreach ([[$bank, Side::Debit], [$sales, Side::Credit]] as [$account, $side]) {
                $lines[] = [
                    'journal_entry_id' => $id, 'workspace_id' => $workspace->id, 'ledger_account_id' => $account, 'side' => $side->value,
                    'amount_minor' => 10_000, 'currency' => 'EGP', 'rate' => '1', 'base_amount_minor' => 10_000, 'base_currency' => 'EGP',
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        DB::table('journal_lines')->insert($lines);
    }

    expect(DB::table('journal_lines')->where('workspace_id', $workspace->id)->count())->toBe(100_000);

    $started = microtime(true);
    $trial = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'));
    expect($trial->isBalanced())->toBeTrue()->and(microtime(true) - $started)->toBeLessThan(2.0);

    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));
    $started = microtime(true);
    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertOk();
    expect(microtime(true) - $started)->toBeLessThan(2.0);
})->group('slow');
