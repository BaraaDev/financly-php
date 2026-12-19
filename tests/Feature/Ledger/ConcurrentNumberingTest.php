<?php

use App\Models\JournalEntry;
use App\Models\Workspace;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;

/**
 * SC-005 (specs/006): 20 postings from separate processes at the same moment get numbers 1–20.
 * Runs only against the test-only PostgreSQL database: composer test:pgsql.
 */
it('numbers 20 simultaneous postings 1 to 20 without gaps or duplicates', function () {
    $workspace = Workspace::factory()->business()->create();
    $workspaceId = $workspace->id;

    // Other processes only see committed rows, so leave the per-test transaction. The next suite run starts from migrate:fresh.
    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $tasks = array_map(fn (int $index) => parallelPosting($workspaceId, $index), range(1, 20));

    $numbers = Concurrency::driver('process')->run($tasks);

    sort($numbers);

    expect($numbers)->toBe(range(1, 20))
        ->and(JournalEntry::query()->withoutGlobalScopes()->where('workspace_id', $workspaceId)->pluck('number')->sort()->values()->all())->toBe(range(1, 20));
})->group('pgsql')->skip(fn () => DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'financly_testing', 'PostgreSQL test database only');
