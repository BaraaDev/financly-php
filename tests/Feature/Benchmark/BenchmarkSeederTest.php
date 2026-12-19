<?php

use App\Ledger\LedgerPoster;
use App\Models\Workspace;
use App\Support\Benchmark\DomainTables;
use Database\Seeders\BenchmarkSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed a fresh in-memory database at a tiny scale and return a checksum per domain table.
 * The bcrypt salt of the shared password is the only value allowed to differ between runs.
 *
 * @return array<string, string>
 */
function seedBenchmarkInto(string $connection): array
{
    config(["database.connections.{$connection}" => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    Artisan::call('migrate', ['--database' => $connection, '--force' => true]);

    $previous = DB::getDefaultConnection();
    DB::setDefaultConnection($connection);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    try {
        app(BenchmarkSeeder::class)->setContainer(app())->__invoke();
    } finally {
        DB::setDefaultConnection($previous);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    $checksums = [];

    foreach (DomainTables::NAMES as $table) {
        $rows = DB::connection($connection)->table($table)->get()
            ->map(fn (object $row): string => json_encode($table === 'users' ? Arr::except((array) $row, 'password') : (array) $row))
            ->sort()
            ->implode("\n");

        $checksums[$table] = md5($rows);
    }

    return $checksums;
}

beforeEach(function () {
    $this->tokensPath = sys_get_temp_dir().'/financly-bench-tokens-'.getmypid().'.json';
    config([
        'financly.benchmark.scale' => 0.003,
        'financly.benchmark.anchor' => '2026-11-20',
        'financly.benchmark.tokens_path' => $this->tokensPath,
    ]);
});

afterEach(function () {
    @unlink($this->tokensPath);
});

it('produces identical rows on two runs with the same scale and anchor', function () {
    $first = seedBenchmarkInto('bench_seed_first');
    $second = seedBenchmarkInto('bench_seed_second');

    expect($second)->toBe($first);
    expect(DB::connection('bench_seed_second')->table('transactions')->count())->toBe(300)
        ->and(DB::connection('bench_seed_second')->table('debts')->count())->toBe(3)
        ->and(DB::connection('bench_seed_second')->table('recurring_rules')->count())->toBe(1)
        ->and(DB::connection('bench_seed_second')->table('money_accounts')->count())->toBe(5)
        ->and(DB::connection('bench_seed_second')->table('debt_payments')->count())->toBeGreaterThan(0);
});

it('leaves every workspace with a zero trial balance', function () {
    seedBenchmarkInto('bench_seed_balance');
    DB::setDefaultConnection('bench_seed_balance');

    try {
        $workspaces = Workspace::query()->get();

        expect($workspaces)->not->toBeEmpty();

        foreach ($workspaces as $workspace) {
            $trialBalance = app(LedgerPoster::class)->trialBalance($workspace, now()->addYears(50));

            expect($trialBalance->isBalanced())->toBeTrue()
                ->and($trialBalance->totalDebit()->isPositive())->toBeTrue();
        }
    } finally {
        DB::setDefaultConnection('sqlite');
    }
});

it('writes a working API token for every bench user to tokens.json', function () {
    seedBenchmarkInto('bench_seed_tokens');

    $file = json_decode(file_get_contents($this->tokensPath), true);

    expect($file['users'])->toHaveCount(4)
        ->and(array_column($file['users'], 'email'))->toBe(['bench+1@financly.test', 'bench+2@financly.test', 'bench+3@financly.test', 'bench+4@financly.test'])
        ->and(array_column($file['users'], 'role'))->toBe(['business_owner', 'business_manager', 'accountant', 'read_only'])
        ->and($file['workspaces'][0])->toHaveKeys(['workspace', 'bank_account', 'expense_category', 'income_category', 'party', 'transaction', 'debt']);

    DB::setDefaultConnection('bench_seed_tokens');

    try {
        foreach ($file['users'] as $user) {
            expect(PersonalAccessToken::findToken($user['token'])?->tokenable->email)->toBe($user['email']);
        }
    } finally {
        DB::setDefaultConnection('sqlite');
    }
});
