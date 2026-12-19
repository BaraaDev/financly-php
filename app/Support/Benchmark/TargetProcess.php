<?php

namespace App\Support\Benchmark;

use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;

/**
 * One labelled benchmark target (spec 008, research R13): how to prepare it, start and stop it, tell
 * whether it is healthy and optimized, and which processes to sample.
 *
 * - php-classic: Herd (nginx + PHP-FPM). The site's config, routes and views are cached with
 *   APP_DEBUG=false and the PHP bench database, and the caches are cleared again on stop.
 * - php-worker: Octane with FrankenPHP on :8200, started with the bench Caddyfile.
 * - rust: the release binary on :8100 with DATABASE_URL set to the Rust bench database.
 */
class TargetProcess
{
    /**
     * @var list<string>
     */
    public const NAMES = ['php-classic', 'php-worker', 'rust'];

    private const DEFAULT_URLS = [
        'php-classic' => 'https://financly-php.devs',
        'php-worker' => 'http://127.0.0.1:8200',
        'rust' => 'http://127.0.0.1:8100',
    ];

    private ?InvokedProcess $process = null;

    public function __construct(
        public readonly string $name,
        public readonly string $baseUrl,
        private ?string $basePath = null,
    ) {
        if (! in_array($name, self::NAMES, true)) {
            throw new InvalidArgumentException("Unknown benchmark target [{$name}]. Use one of: ".implode(', ', self::NAMES).'.');
        }

        $this->basePath ??= base_path();
    }

    /**
     * The target with its base URL, which BENCH_PHP_CLASSIC_URL, BENCH_PHP_WORKER_URL or BENCH_RUST_URL can override.
     */
    public static function make(string $name): self
    {
        $variable = 'BENCH_'.strtoupper(str_replace('-', '_', $name)).'_URL';

        return new self($name, rtrim((string) (getenv($variable) ?: (self::DEFAULT_URLS[$name] ?? '')), '/'));
    }

    public function edition(): string
    {
        return $this->name === 'rust' ? 'rust' : 'php';
    }

    public function database(): string
    {
        return TemplateDatabases::databasesOf($this->edition())['database'];
    }

    /**
     * Targets that keep database connections open across requests must be restarted around a database reset.
     */
    public function keepsConnections(): bool
    {
        return $this->name !== 'php-classic';
    }

    public function start(): void
    {
        DatabaseGuard::ensure($this->database());

        match ($this->name) {
            'php-classic' => $this->cacheHerdSite(),
            'php-worker' => $this->process = Process::path($this->basePath)
                ->env(['DB_DATABASE' => $this->database(), 'APP_DEBUG' => 'false'])
                ->forever()
                ->start([PHP_BINARY, 'artisan', 'octane:start', '--server=frankenphp', '--host=127.0.0.1', '--port='.$this->port(), '--caddyfile=tests/Benchmark/octane/Caddyfile', '--no-interaction']),
            'rust' => $this->process = Process::path($this->basePath.'/../rust')
                ->forever()
                ->start(TemplateDatabases::cleanEnvironment(
                    ['DATABASE_URL' => $this->rustDatabaseUrl(), 'APP_DEBUG' => 'false'],
                    [$this->rustBinary(), 'serve', '--host', '127.0.0.1', '--port', (string) $this->port()],
                )),
        };
    }

    public function stop(): void
    {
        if ($this->name === 'php-classic') {
            foreach (['config:clear', 'route:clear'] as $command) {
                Process::path($this->basePath)->run([PHP_BINARY, 'artisan', $command, '--no-interaction']);
            }

            return;
        }

        if ($this->process !== null) {
            foreach ($this->pids() as $pid) {
                Process::run(['kill', '-TERM', (string) $pid]);
            }

            $this->process->stop(5);
            $this->process = null;
        }
    }

    /**
     * Poll /up until it answers 2xx.
     */
    public function waitUntilHealthy(int $timeoutSeconds = 30): bool
    {
        $attempts = max(1, $timeoutSeconds * 4);

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($this->isHealthy()) {
                return true;
            }

            Sleep::for(250)->milliseconds();
        }

        return false;
    }

    public function isHealthy(): bool
    {
        try {
            return Http::withoutVerifying()->timeout(2)->get($this->baseUrl.'/up')->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /**
     * Ask for a missing JSON route: a debug build answers with the exception class, file or trace.
     */
    public function debugEnabled(): bool
    {
        try {
            $response = Http::withoutVerifying()->timeout(5)->acceptJson()->get($this->baseUrl.'/__financly_benchmark_debug_probe');
        } catch (ConnectionException) {
            return false;
        }

        $body = $response->json();

        return is_array($body)
            ? array_intersect(['exception', 'trace', 'file', 'line'], array_keys($body)) !== []
            : str_contains($response->body(), 'Stack trace') || str_contains($response->body(), 'Whoops');
    }

    /**
     * Why this target is not an optimized build, or null when it is (FR-023).
     */
    public function buildProblem(): ?string
    {
        if ($this->name === 'rust') {
            return Process::run(['test', '-x', $this->rustBinary()])->successful()
                ? null
                : '../rust/target/release/rust is missing: run `cargo build --release` in ../rust/ (debug builds are refused).';
        }

        if ($this->name === 'php-classic') {
            $cache = json_decode(Process::path($this->basePath)->run([PHP_BINARY, 'artisan', 'about', '--only=cache', '--json'])->output(), true)['cache'] ?? [];

            return ($cache['config'] ?? false) && ($cache['routes'] ?? false)
                ? null
                : 'the Laravel config and route caches are missing for php-classic.';
        }

        return null;
    }

    /**
     * The process tree roots to sample: the started process, or Herd's PHP-FPM pool.
     *
     * @return list<int>
     */
    public function pids(): array
    {
        if ($this->name === 'php-classic') {
            return self::integers(Process::run(['pgrep', '-f', 'php-fpm'])->output());
        }

        $root = $this->process?->id();

        return $root === null ? [] : [$root, ...self::descendantsOf($root)];
    }

    /**
     * Serving mode and versions for conditions.json.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = ['base_url' => $this->baseUrl, 'database' => $this->database()];

        if ($this->name === 'rust') {
            return [
                ...$details,
                'serving_mode' => 'rust release binary (Laravel for Rust serve)',
                'framework' => 'laravel-rust '.self::lockedVersion($this->basePath.'/../rust/Cargo.lock', 'laravel-rust'),
                'rustc' => trim(Process::run(['rustc', '--version'])->output()),
                'build_profile' => $this->buildProblem() === null ? 'release' : 'missing',
            ];
        }

        $php = $this->name === 'php-classic'
            ? Http::withoutVerifying()->timeout(5)->get($this->baseUrl.'/up')->header('X-Powered-By')
            : trim(Process::run(['frankenphp', 'version'])->output());

        return [
            ...$details,
            'serving_mode' => $this->name === 'php-classic' ? 'Herd nginx + PHP-FPM, config/route/view caches' : 'Laravel Octane + FrankenPHP worker mode',
            'framework' => 'laravel/framework '.app()->version(),
            'php' => $php ?: 'unknown',
            'opcache' => $this->name === 'php-classic' ? 'Herd default (enabled)' : 'FrankenPHP worker (application kept in memory)',
        ];
    }

    public function port(): int
    {
        return (int) (parse_url($this->baseUrl, PHP_URL_PORT) ?: ($this->name === 'rust' ? 8100 : 8200));
    }

    private function cacheHerdSite(): void
    {
        foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
            $this->ensureSucceeded($command, Process::path($this->basePath)
                ->env(['DB_DATABASE' => $this->database(), 'APP_DEBUG' => 'false'])
                ->run([PHP_BINARY, 'artisan', $command, '--no-interaction']));
        }
    }

    private function rustBinary(): string
    {
        return $this->basePath.'/../rust/target/release/rust';
    }

    private function rustDatabaseUrl(): string
    {
        $connection = config('database.connections.bench_rust');
        $password = (string) $connection['password'];
        $credentials = rawurlencode((string) $connection['username']).($password !== '' ? ':'.rawurlencode($password) : '');

        return "postgres://{$credentials}@{$connection['host']}:{$connection['port']}/".DatabaseGuard::ensure($this->database());
    }

    /**
     * @return list<int>
     */
    private static function descendantsOf(int $pid): array
    {
        $children = self::integers(Process::run(['pgrep', '-P', (string) $pid])->output());

        return array_merge($children, ...array_map(fn (int $child): array => self::descendantsOf($child), $children));
    }

    /**
     * @return list<int>
     */
    private static function integers(string $output): array
    {
        return array_values(array_map('intval', array_filter(preg_split('/\s+/', trim($output)) ?: [], 'ctype_digit')));
    }

    private static function lockedVersion(string $lockFile, string $package): string
    {
        $lock = is_file($lockFile) ? (string) file_get_contents($lockFile) : '';

        return preg_match('/name = "'.preg_quote($package, '/').'"\nversion = "([^"]+)"/', $lock, $match) === 1 ? $match[1] : 'unknown';
    }

    private function ensureSucceeded(string $step, ProcessResult $result): void
    {
        if ($result->failed()) {
            throw new RuntimeException("{$this->name}: {$step} failed: ".trim($result->errorOutput() ?: $result->output()));
        }
    }
}
