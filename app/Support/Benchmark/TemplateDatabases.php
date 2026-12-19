<?php

namespace App\Support\Benchmark;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

/**
 * Builds and clones the benchmark databases (spec 008, research R5). Every database this class drops,
 * creates or writes passes DatabaseGuard first, so `financly` and `financly_rust` are never touched.
 */
class TemplateDatabases
{
    /**
     * Edition => [template connection, target connection]. php-classic and php-worker share the PHP one.
     *
     * @var array<string, array{template: string, database: string}>
     */
    public const CONNECTIONS = [
        'php' => ['template' => 'bench_php_template', 'database' => 'bench_php'],
        'rust' => ['template' => 'bench_rust_template', 'database' => 'bench_rust'],
    ];

    /**
     * Columns written by only one edition (encrypted payloads), cleared in the Rust copy (data-model.md).
     */
    private const CLEAR_IN_RUST_COPY = [
        'UPDATE users SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_confirmed_at = NULL',
        'DELETE FROM passkeys',
    ];

    /**
     * The database names of an edition, from the bench connections in config/database.php.
     *
     * @return array{template: string, database: string}
     */
    public static function databasesOf(string $edition): array
    {
        $connections = self::CONNECTIONS[$edition] ?? throw new InvalidArgumentException("Unknown edition [{$edition}].");

        return [
            'template' => (string) config("database.connections.{$connections['template']}.database"),
            'database' => (string) config("database.connections.{$connections['database']}.database"),
        ];
    }

    public function __construct(
        private ?string $rustDirectory = null,
        private ?string $artisanDirectory = null,
    ) {
        $this->rustDirectory ??= base_path('../rust');
        $this->artisanDirectory ??= base_path();
    }

    /**
     * Recreate the PHP template and fill it with `migrate:fresh --seed --seeder=BenchmarkSeeder`.
     */
    public function buildPhpTemplate(float $scale = 1, ?string $tokensPath = null): void
    {
        if (app()->configurationIsCached()) {
            throw new RuntimeException('The configuration is cached: run `php artisan config:clear` before reseeding, so the bench connections and BENCH_SCALE are read.');
        }

        $template = self::databasesOf('php')['template'];
        $this->recreate($template);

        $this->ensureSucceeded("migrate:fresh --seed on {$template}", Process::path($this->artisanDirectory)
            ->env(array_filter(['BENCH_SCALE' => (string) $scale, 'BENCH_TOKENS_PATH' => $tokensPath]))
            ->forever()
            ->run([PHP_BINARY, 'artisan', 'migrate:fresh', '--database=bench_php_template', '--seed', '--seeder=BenchmarkSeeder', '--force', '--no-interaction']));
    }

    /**
     * Recreate the Rust template with the Rust migrations, then copy the domain-table rows of the PHP template.
     */
    public function buildRustTemplate(): void
    {
        $phpTemplate = self::databasesOf('php')['template'];
        $template = self::databasesOf('rust')['template'];

        $this->recreate($template);

        $this->ensureSucceeded("Rust migrate on {$template}", Process::path($this->rustDirectory)
            ->timeout(300)
            ->run(self::cleanEnvironment(['DATABASE_URL' => $this->url($template)], [$this->rustBinary(), 'migrate', '--no-interaction'])));

        $tables = (int) trim($this->psql($template, "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name IN ('".implode("', '", DomainTables::NAMES)."')")->output());

        if ($tables !== count(DomainTables::NAMES)) {
            throw new RuntimeException("Rust migrate left {$template} with {$tables} of the ".count(DomainTables::NAMES).' domain tables.');
        }

        $this->psql($template, 'TRUNCATE '.implode(', ', DomainTables::NAMES).' RESTART IDENTITY CASCADE');

        $dumpFile = tempnam(sys_get_temp_dir(), 'financly-bench-data-');

        try {
            $command = [...$this->connectionArguments('pg_dump'), '--data-only', '--disable-triggers', '--no-owner', '--no-privileges', '--file', $dumpFile];

            foreach (DomainTables::NAMES as $table) {
                array_push($command, '--table', "public.{$table}");
            }

            $command[] = DatabaseGuard::ensure($phpTemplate);

            $this->ensureSucceeded("pg_dump --data-only of {$phpTemplate}", Process::env($this->passwordEnvironment())->timeout(900)->run($command));
            $this->ensureSucceeded("loading the data into {$template}", Process::env($this->passwordEnvironment())->timeout(900)->run([
                ...$this->connectionArguments('psql'), '--quiet', '--set', 'ON_ERROR_STOP=1', '--file', $dumpFile, DatabaseGuard::ensure($template),
            ]));
        } finally {
            @unlink($dumpFile);
        }

        foreach (self::CLEAR_IN_RUST_COPY as $statement) {
            $this->psql($template, $statement);
        }
    }

    /**
     * Replace an edition's target database with a fresh clone of its template (about one second).
     */
    public function reset(string $edition): void
    {
        $databases = self::databasesOf($edition);

        $this->recreate($databases['database'], $databases['template']);
    }

    public function exists(string $database): bool
    {
        return trim($this->psql('postgres', "SELECT 1 FROM pg_database WHERE datname = '".DatabaseGuard::ensure($database)."'", write: false)->output()) === '1';
    }

    /**
     * Row counts of the domain tables, for the run conditions.
     *
     * @return array<string, int>
     */
    public function rowCounts(string $database): array
    {
        $selects = array_map(fn (string $table): string => "SELECT '{$table}', count(*) FROM {$table}", DomainTables::NAMES);
        $output = $this->psql($database, implode(' UNION ALL ', $selects), write: false)->output();

        $counts = [];

        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if (str_contains($line, '|')) {
                [$table, $count] = explode('|', $line, 2);
                $counts[$table] = (int) $count;
            }
        }

        ksort($counts);

        return $counts;
    }

    /**
     * PostgreSQL version and the settings that matter for the comparison (read-only).
     *
     * @return array{version: string, settings: array<string, string>}
     */
    public function serverInfo(): array
    {
        $settings = [];
        $output = $this->psql('postgres', "SELECT name || '=' || setting FROM pg_settings WHERE name IN ('shared_buffers', 'work_mem', 'effective_cache_size', 'max_connections', 'fsync', 'synchronous_commit') ORDER BY name", write: false)->output();

        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if (str_contains($line, '=')) {
                [$name, $value] = explode('=', $line, 2);
                $settings[$name] = $value;
            }
        }

        return [
            'version' => trim($this->psql('postgres', 'SHOW server_version', write: false)->output()),
            'settings' => $settings,
        ];
    }

    private function recreate(string $database, ?string $template = null): void
    {
        $database = DatabaseGuard::ensure($database);
        $suffix = $template !== null ? ' TEMPLATE "'.DatabaseGuard::ensure($template).'"' : '';

        $this->psql('postgres', "DROP DATABASE IF EXISTS \"{$database}\" WITH (FORCE)", write: false);
        $this->psql('postgres', "CREATE DATABASE \"{$database}\"{$suffix}", write: false);
    }

    /**
     * Run one SQL statement. Writes are allowed only on bench databases; `postgres` is used for
     * DROP/CREATE DATABASE statements whose names were checked by the caller.
     */
    private function psql(string $database, string $sql, bool $write = true): ProcessResult
    {
        if ($write) {
            DatabaseGuard::ensure($database);
        }

        $result = Process::env($this->passwordEnvironment())->timeout(300)->run([
            ...$this->connectionArguments('psql'), '--no-psqlrc', '--tuples-only', '--no-align', '--set', 'ON_ERROR_STOP=1', '--command', $sql, $database,
        ]);

        return $this->ensureSucceeded("psql on [{$database}]", $result);
    }

    /**
     * @return list<string>
     */
    private function connectionArguments(string $binary): array
    {
        $connection = config('database.connections.bench_php');

        return [$binary, '--host', (string) $connection['host'], '--port', (string) $connection['port'], '--username', (string) $connection['username']];
    }

    /**
     * @return array<string, string>
     */
    private function passwordEnvironment(): array
    {
        return ['PGPASSWORD' => (string) config('database.connections.bench_php.password')];
    }

    private function url(string $database): string
    {
        $connection = config('database.connections.bench_php');
        $password = (string) $connection['password'];
        $credentials = rawurlencode((string) $connection['username']).($password !== '' ? ':'.rawurlencode($password) : '');

        return "postgres://{$credentials}@{$connection['host']}:{$connection['port']}/".DatabaseGuard::ensure($database);
    }

    /**
     * Run a command with only PATH, HOME and the given variables, so the Rust edition reads its own
     * rust/.env instead of the PHP edition's variables that this process inherited.
     *
     * @param  array<string, string>  $variables
     * @param  list<string>  $command
     * @return list<string>
     */
    public static function cleanEnvironment(array $variables, array $command): array
    {
        $pairs = array_map(fn (string $key, string $value): string => "{$key}={$value}", array_keys($variables), $variables);

        return ['env', '-i', 'PATH='.(getenv('PATH') ?: '/usr/bin:/bin'), 'HOME='.(getenv('HOME') ?: '/tmp'), ...$pairs, ...$command];
    }

    private function rustBinary(): string
    {
        $release = $this->rustDirectory.'/target/release/rust';

        return is_file($release) ? $release : $this->rustDirectory.'/target/debug/rust';
    }

    private function ensureSucceeded(string $step, ProcessResult $result): ProcessResult
    {
        if ($result->failed()) {
            throw new RuntimeException("{$step} failed: ".trim($result->errorOutput() ?: $result->output()));
        }

        return $result;
    }
}
