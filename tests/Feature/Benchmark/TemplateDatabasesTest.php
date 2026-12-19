<?php

use App\Support\Benchmark\TemplateDatabases;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Fake every process and record its command line; outputs are chosen by the first matching substring.
 *
 * @param  array<string, string>  $outputs
 */
function fakeProcesses(array $outputs = []): ArrayObject
{
    $commands = new ArrayObject;

    Process::fake(function (PendingProcess $process) use ($commands, $outputs) {
        $command = is_array($process->command) ? implode(' ', $process->command) : $process->command;
        $commands->append($command);

        foreach ($outputs as $needle => $output) {
            if (str_contains($command, $needle)) {
                return Process::result($output);
            }
        }

        return Process::result();
    });

    return $commands;
}

it('replaces the target database with a clone of its template', function () {
    $commands = fakeProcesses();

    (new TemplateDatabases)->reset('rust');

    expect($commands)->toHaveCount(2)
        ->and($commands[0])->toEndWith('--command DROP DATABASE IF EXISTS "financly_bench_rust" WITH (FORCE) postgres')
        ->and($commands[1])->toEndWith('--command CREATE DATABASE "financly_bench_rust" TEMPLATE "financly_bench_rust_template" postgres');
});

it('rejects an unknown edition without running anything', function () {
    Process::fake();

    expect(fn () => (new TemplateDatabases)->reset('financly'))->toThrow(InvalidArgumentException::class);

    Process::assertNothingRan();
});

it('seeds the PHP template only through the bench connection', function () {
    $commands = fakeProcesses();

    (new TemplateDatabases)->buildPhpTemplate(0.5, '/tmp/tokens.json');

    expect($commands[0])->toContain('DROP DATABASE IF EXISTS "financly_bench_php_template"')
        ->and($commands[1])->toContain('CREATE DATABASE "financly_bench_php_template" postgres')
        ->and($commands[2])->toEndWith('artisan migrate:fresh --database=bench_php_template --seed --seeder=BenchmarkSeeder --force --no-interaction');

    Process::assertRan(fn (PendingProcess $process): bool => str_contains(implode(' ', (array) $process->command), 'migrate:fresh')
        && $process->environment === ['BENCH_SCALE' => '0.5', 'BENCH_TOKENS_PATH' => '/tmp/tokens.json']);
});

it('copies the PHP template data into the Rust template without the encrypted columns', function () {
    $commands = fakeProcesses(['information_schema.tables' => '33']);

    (new TemplateDatabases)->buildRustTemplate();

    expect($commands[2])->toContain('env -i')->toContain('DATABASE_URL=postgres://root@127.0.0.1:5431/financly_bench_rust_template')->toEndWith('migrate --no-interaction')
        ->and($commands[4])->toStartWith('psql')->toContain('TRUNCATE attachments')->toEndWith('financly_bench_rust_template')
        ->and($commands[5])->toStartWith('pg_dump')->toContain('--data-only')->toEndWith('financly_bench_php_template')
        ->and($commands[6])->toStartWith('psql')->toEndWith('financly_bench_rust_template')
        ->and($commands[7])->toContain('UPDATE users SET two_factor_secret = NULL')
        ->and($commands[8])->toContain('DELETE FROM passkeys');
});

it('stops before copying data when the Rust migrations did not create the domain tables', function () {
    fakeProcesses(['information_schema.tables' => '3']);

    expect(fn () => (new TemplateDatabases)->buildRustTemplate())->toThrow(RuntimeException::class, 'with 3 of the 33 domain tables');

    Process::assertDidntRun(fn (PendingProcess $process): bool => ($process->command[0] ?? '') === 'pg_dump');
});
