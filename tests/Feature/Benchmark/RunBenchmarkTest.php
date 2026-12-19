<?php

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/**
 * Fake every external process the benchmark runs; record the command lines.
 */
function fakeBenchmarkProcesses(): ArrayObject
{
    $commands = new ArrayObject;

    Process::fake(function (PendingProcess $process) use ($commands) {
        $command = is_array($process->command) ? implode(' ', $process->command) : $process->command;
        $commands->append($command);

        return match (true) {
            str_contains($command, 'pg_database') => Process::result('1'),
            str_contains($command, 'artisan about') => Process::result('{"cache":{"config":true,"routes":true,"views":true}}'),
            default => Process::result(),
        };
    });

    return $commands;
}

/**
 * The /up, debug probe and scenario responses of healthy, optimized targets.
 *
 * @param  array<string, mixed>  $overrides
 */
function fakeBenchmarkTargets(array $overrides = []): void
{
    $defaults = [
        '*/up' => Http::response('ok'),
        '*/__financly_benchmark_debug_probe' => Http::response(['message' => 'Not Found'], 404),
        '*/api/v1/me' => Http::response(['id' => 1, 'email' => 'bench+1@financly.test']),
        '*/login' => Http::response('<input name="_token" value="csrf">'),
    ];

    Http::fake([...$overrides, ...array_diff_key($defaults, $overrides), '*' => Http::response('<html>Bench business 1</html>')]);
}

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/financly-run-benchmark-'.getmypid().'-'.uniqid();
    File::ensureDirectoryExists($this->root);
    File::put($this->root.'/tokens.json', json_encode([
        'scale' => 1,
        'anchor' => '2026-11-20',
        'users' => [['n' => 1, 'email' => 'bench+1@financly.test', 'password' => 'bench-password', 'role' => 'business_owner', 'owner' => true, 'workspace' => '01jworkspace', 'token' => '1|token']],
        'workspaces' => [['workspace' => '01jworkspace', 'bank_account' => '01jbank', 'transaction' => '01jtransaction', 'debt' => '01jdebt', 'party' => '01jparty']],
    ]));

    config([
        'financly.benchmark.tokens_path' => $this->root.'/tokens.json',
        'financly.benchmark.output_path' => $this->root.'/runs',
    ]);

    Sleep::fake();
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('exits with 2 when a target is not reachable on /up', function () {
    fakeBenchmarkProcesses();
    fakeBenchmarkTargets(['127.0.0.1:8100/up' => Http::response('', 503)]);

    $this->artisan('financly:benchmark', ['--targets' => 'rust', '--scenarios' => ['api.me'], '--concurrency' => '1', '--allow-busy' => true])
        ->expectsOutputToContain('rust: not reachable on http://127.0.0.1:8100/up.')
        ->assertExitCode(2);
});

it('refuses a target that runs with APP_DEBUG on', function () {
    $commands = fakeBenchmarkProcesses();
    fakeBenchmarkTargets(['*/__financly_benchmark_debug_probe' => Http::response(['message' => 'Not Found', 'exception' => 'NotFoundHttpException', 'trace' => []], 404)]);

    $this->artisan('financly:benchmark', ['--targets' => 'rust', '--scenarios' => ['api.me'], '--concurrency' => '1', '--allow-busy' => true])
        ->expectsOutputToContain('APP_DEBUG is on')
        ->assertExitCode(2);

    expect(collect($commands)->contains(fn (string $command): bool => str_starts_with($command, 'k6 run')))->toBeFalse();
});

it('runs a debug target with --allow-debug and stamps the report NOT VALID', function () {
    fakeBenchmarkProcesses();
    fakeBenchmarkTargets(['*/__financly_benchmark_debug_probe' => Http::response(['message' => 'Not Found', 'trace' => []], 404)]);

    $this->artisan('financly:benchmark', ['--targets' => 'rust', '--scenarios' => ['api.me'], '--concurrency' => '1', '--allow-busy' => true, '--allow-debug' => true])
        ->assertExitCode(1);

    $run = File::directories($this->root.'/runs')[0];

    expect(file_get_contents("{$run}/report.md"))->toContain('**NOT VALID**')
        ->and(json_decode(file_get_contents("{$run}/results.json"), true)['valid'])->toBeFalse();
});

it('refuses to reset a database that does not match the guard', function () {
    $commands = fakeBenchmarkProcesses();
    fakeBenchmarkTargets();
    config(['database.connections.bench_php.database' => 'financly']);

    $this->artisan('financly:benchmark', ['--targets' => 'php-classic', '--scenarios' => ['api.me'], '--concurrency' => '1', '--allow-busy' => true])
        ->expectsOutputToContain('Bench database [financly] does not match')
        ->assertExitCode(2);

    expect(collect($commands)->filter(fn (string $command): bool => str_contains($command, 'DROP DATABASE') || str_contains($command, 'migrate:fresh') || str_contains($command, 'config:cache')))->toBeEmpty();
});

it('measures only the selected targets and scenarios', function () {
    $commands = fakeBenchmarkProcesses();
    fakeBenchmarkTargets();

    $this->artisan('financly:benchmark', ['--targets' => 'rust', '--scenarios' => ['api.me,web.dash*'], '--concurrency' => '1,5', '--allow-busy' => true]);

    $run = File::directories($this->root.'/runs')[0];
    $results = collect(json_decode(file_get_contents("{$run}/results.json"), true)['results']);
    $k6Runs = collect($commands)->filter(fn (string $command): bool => str_contains($command, '--summary-export'));

    expect($results->pluck('edition')->unique()->values()->all())->toBe(['rust'])
        ->and($results->map(fn (array $result): string => "{$result['scenario']} c{$result['concurrency']}")->sort()->values()->all())
        ->toBe(['api.me c1', 'api.me c5', 'web.dashboard c1', 'web.dashboard c5'])
        ->and($k6Runs)->toHaveCount(4)
        ->and(collect($commands)->contains(fn (string $command): bool => str_contains($command, 'octane:start') || str_contains($command, 'config:cache')))->toBeFalse()
        ->and(collect($commands)->contains(fn (string $command): bool => str_contains($command, 'serve --host 127.0.0.1 --port 8100')))->toBeTrue()
        ->and(File::files($run))->not->toBeEmpty()
        ->and("{$run}/conditions.json")->toBeFile()
        ->and("{$run}/report.md")->toBeFile();
});

it('only resets the bench databases with --scenarios=none', function () {
    $commands = fakeBenchmarkProcesses();
    fakeBenchmarkTargets();

    $this->artisan('financly:benchmark', ['--scenarios' => ['none'], '--allow-busy' => true])
        ->expectsOutputToContain('Bench databases ready')
        ->assertExitCode(0);

    $created = collect($commands)->filter(fn (string $command): bool => str_contains($command, 'CREATE DATABASE'));

    expect($created->contains(fn (string $command): bool => str_contains($command, '"financly_bench_php" TEMPLATE')))->toBeTrue()
        ->and($created->contains(fn (string $command): bool => str_contains($command, '"financly_bench_rust" TEMPLATE')))->toBeTrue()
        ->and(collect($commands)->contains(fn (string $command): bool => str_contains($command, 'k6 run') || str_contains($command, 'octane:start') || str_contains($command, ' serve ')))->toBeFalse()
        ->and(File::isDirectory($this->root.'/runs'))->toBeFalse();
});
