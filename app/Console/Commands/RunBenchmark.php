<?php

namespace App\Console\Commands;

use App\Support\Benchmark\DatabaseGuard;
use App\Support\Benchmark\ParityNormalizer;
use App\Support\Benchmark\ReportWriter;
use App\Support\Benchmark\ResourceSampler;
use App\Support\Benchmark\Scenarios;
use App\Support\Benchmark\TargetProcess;
use App\Support\Benchmark\TemplateDatabases;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Throwable;

#[Signature('financly:benchmark
    {--targets= : Comma-separated targets: php-classic, php-worker, rust (default: by profile)}
    {--profile=quick : quick (under 30 minutes) or full}
    {--scenarios=* : Scenario keys or globs, comma-separated, e.g. api.*,web.dashboard; none only builds the bench databases}
    {--concurrency=1,10,50 : Comma-separated numbers of concurrent clients}
    {--scale=1 : BENCH_SCALE for the seed dataset}
    {--reseed : Rebuild both template databases first}
    {--allow-debug : Run on unoptimized builds; the report is stamped NOT VALID}
    {--allow-busy : Run even when the 1-minute load average is 1.0 or more; the report notes it}')]
#[Description('Compare the PHP and Rust editions under load and write a report (spec 008, contracts/benchmark.md)')]
class RunBenchmark extends Command
{
    /**
     * @var array<string, array{targets: list<string>, window: int, warmup: int, mixed: int, repetitions: int}>
     */
    public const PROFILES = [
        'quick' => ['targets' => ['php-classic', 'rust'], 'window' => 4, 'warmup' => 10, 'mixed' => 60, 'repetitions' => 1],
        'full' => ['targets' => ['php-classic', 'php-worker', 'rust'], 'window' => 15, 'warmup' => 30, 'mixed' => 180, 'repetitions' => 3],
    ];

    public const PREFLIGHT_FAILED = 2;

    private const RECEIPT_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $directory;

    private string $tokensPath;

    /**
     * @var array<string, mixed>
     */
    private array $tokens = [];

    /**
     * @var list<string>
     */
    private array $notes = [];

    /**
     * Steps: preflight → reseed → correctness pass → load pass → report. Exit 0 complete, 1 flagged, 2 preflight failed.
     */
    public function handle(TemplateDatabases $databases): int
    {
        $profileName = (string) $this->option('profile');
        $profile = self::PROFILES[$profileName] ?? null;

        if ($profile === null) {
            return $this->refuse(["Unknown profile [{$profileName}]: use quick or full."]);
        }

        $targetNames = $this->listOption('targets') ?: $profile['targets'];
        $concurrency = array_values(array_unique(array_map('intval', $this->listOption('concurrency') ?: ['1', '10', '50'])));
        $scenarios = Scenarios::load()->matching(implode(',', (array) $this->option('scenarios')) ?: '*');

        $problems = $this->staticPreflight($targetNames, $scenarios, $concurrency);

        if ($problems !== []) {
            return $this->refuse($problems);
        }

        $runId = now()->format('Ymd-His');
        $this->directory = rtrim((string) config('financly.benchmark.output_path'), '/')."/{$runId}";
        $this->tokensPath = (string) config('financly.benchmark.tokens_path');

        if ($this->databasesOnly()) {
            return $this->prepareDatabases($databases, $targetNames);
        }

        File::ensureDirectoryExists($this->directory.'/k6');
        $startedAt = now()->toIso8601String();

        try {
            $this->reseedIfNeeded($databases, $targetNames);
        } catch (Throwable $exception) {
            return $this->refuse(['Reseeding failed: '.$exception->getMessage()]);
        }

        $this->tokens = json_decode((string) @file_get_contents($this->tokensPath), true) ?: [];

        if (($this->tokens['users'] ?? []) === []) {
            return $this->refuse(["{$this->tokensPath} has no bench users: run with --reseed."]);
        }

        File::put($this->directory.'/k6/scenarios.json', json_encode($scenarios->forK6(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $targets = array_map(fn (string $name): TargetProcess => TargetProcess::make($name), $targetNames);
        $debugTargets = [];

        foreach (array_unique(array_map(fn (TargetProcess $target): string => $target->edition(), $targets)) as $edition) {
            $databases->reset($edition);
        }

        try {
            $problems = $this->startAndCheck($targets, $debugTargets);

            if ($problems !== []) {
                return $this->refuse($problems);
            }

            $this->info('Correctness pass…');
            $correctness = $this->correctnessPass($targets, $scenarios);
            $notPorted = $this->notPorted($correctness, $scenarios);
        } finally {
            foreach ($targets as $target) {
                $target->stop();
            }
        }

        $sampler = new ResourceSampler($this->directory.'/resources.csv');
        $results = [];

        foreach ($targets as $target) {
            $this->info("Load pass: {$target->name}…");
            $results = [...$results, ...$this->loadPass($target, $scenarios, $concurrency, $profile, $notPorted, $databases, $sampler)];
        }

        $writer = new ReportWriter($this->directory);
        $results = $writer->write([
            'run_id' => $runId,
            'profile' => $profileName,
            'targets' => $targetNames,
            'concurrency' => $concurrency,
            'valid' => $debugTargets === [],
            'debug_targets' => $debugTargets,
            'results' => $results,
            'correctness' => $correctness,
            'not_ported' => array_values(array_map(fn (string $scenario, ?string $gap): array => ['scenario' => $scenario, 'gap' => $gap], array_keys($notPorted), $notPorted)),
            'notes' => $this->notes,
            'conditions' => $this->conditions($targets, $databases, $startedAt),
        ]);

        $this->printSummary($results);

        $flagged = collect($results)->contains(fn (array $result): bool => $result['flags'] !== [])
            || collect($correctness)->contains(fn (array $check): bool => ! in_array($check['status'], ['match', 'ok'], true))
            || $debugTargets !== [] || $this->notes !== [];

        return $flagged ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Checks that need no running target: names, scenarios, database guard, k6 and an idle machine.
     *
     * @param  list<string>  $targetNames
     * @param  list<int>  $concurrency
     * @return list<string>
     */
    private function staticPreflight(array $targetNames, Scenarios $scenarios, array $concurrency): array
    {
        $problems = [];

        foreach (array_diff($targetNames, TargetProcess::NAMES) as $unknown) {
            $problems[] = "Unknown target [{$unknown}]: use ".implode(', ', TargetProcess::NAMES).'.';
        }

        if ($scenarios->keys() === [] && ! $this->databasesOnly()) {
            $problems[] = 'No scenario matches --scenarios='.implode(',', (array) $this->option('scenarios')).'.';
        }

        if ($concurrency === [] || min($concurrency) < 1) {
            $problems[] = 'Concurrency levels must be positive numbers.';
        }

        foreach (array_keys(TemplateDatabases::CONNECTIONS) as $edition) {
            foreach (TemplateDatabases::databasesOf($edition) as $database) {
                if (! DatabaseGuard::allows($database)) {
                    $problems[] = "Bench database [{$database}] does not match ".DatabaseGuard::PATTERN.': refusing to reset it.';
                }
            }
        }

        if (Process::run(['k6', 'version'])->failed()) {
            $problems[] = 'k6 is not installed (brew install k6).';
        }

        $load = sys_getloadavg()[0] ?? 0.0;

        if ($load >= 1.0) {
            if (! $this->option('allow-busy')) {
                $problems[] = sprintf('The machine is busy (1-minute load %.2f, needs < 1.0). Wait, or pass --allow-busy.', $load);
            } else {
                $this->notes[] = sprintf('Busy machine: the 1-minute load was %.2f at the start (--allow-busy).', $load);
            }
        }

        return $problems;
    }

    /**
     * `--scenarios=none`: build the templates when asked or missing, then give both editions a fresh
     * working database, for the contract and screen parity suites.
     *
     * @param  list<string>  $targetNames
     */
    private function prepareDatabases(TemplateDatabases $databases, array $targetNames): int
    {
        try {
            $this->reseedIfNeeded($databases, $targetNames);

            foreach (array_keys(TemplateDatabases::CONNECTIONS) as $edition) {
                $databases->reset($edition);
            }
        } catch (Throwable $exception) {
            return $this->refuse(['Reseeding failed: '.$exception->getMessage()]);
        }

        $this->info('Bench databases ready (--scenarios=none: nothing measured).');

        return self::SUCCESS;
    }

    private function databasesOnly(): bool
    {
        return (array) $this->option('scenarios') === ['none'];
    }

    /**
     * @param  list<string>  $targetNames
     */
    private function reseedIfNeeded(TemplateDatabases $databases, array $targetNames): void
    {
        $missing = ! is_file($this->tokensPath)
            || ! $databases->exists(TemplateDatabases::databasesOf('php')['template'])
            || ! $databases->exists(TemplateDatabases::databasesOf('rust')['template']);

        if (! $this->option('reseed') && ! $missing) {
            return;
        }

        $this->info('Building the template databases (BenchmarkSeeder, scale '.$this->option('scale').')…');
        $databases->buildPhpTemplate((float) $this->option('scale'), $this->tokensPath);
        $databases->buildRustTemplate();
    }

    /**
     * Start every target and check that it is reachable, optimized and not in debug mode.
     *
     * @param  list<TargetProcess>  $targets
     * @param  list<string>  $debugTargets
     * @return list<string>
     */
    private function startAndCheck(array $targets, array &$debugTargets): array
    {
        $problems = [];

        foreach ($targets as $target) {
            $buildProblem = $target->buildProblem();

            if ($target->name === 'rust' && $buildProblem !== null) {
                $problems[] = "rust: {$buildProblem}";

                continue;
            }

            try {
                $target->start();
            } catch (Throwable $exception) {
                $problems[] = "{$target->name}: could not start: ".$exception->getMessage();

                continue;
            }

            if (! $target->waitUntilHealthy(60)) {
                $problems[] = "{$target->name}: not reachable on {$target->baseUrl}/up.";

                continue;
            }

            $buildProblem = $target->buildProblem();
            $debug = $target->debugEnabled();

            if ($buildProblem !== null || $debug) {
                $reason = $buildProblem ?? 'APP_DEBUG is on (the error page shows a stack trace).';

                if ($this->option('allow-debug')) {
                    $debugTargets[] = $target->name;
                    $this->warn("{$target->name}: {$reason} Continuing because of --allow-debug: the report is NOT VALID.");
                } else {
                    $problems[] = "{$target->name}: {$reason} Use an optimized build, or --allow-debug.";
                }
            }
        }

        return $problems;
    }

    /**
     * Run every scenario once on every target and compare each target with the PHP reference.
     *
     * @param  list<TargetProcess>  $targets
     * @return list<array{scenario: string, target: string, status: string, detail: ?string}>
     */
    private function correctnessPass(array $targets, Scenarios $scenarios): array
    {
        $reference = collect($targets)->first(fn (TargetProcess $target): bool => $target->edition() === 'php');
        $variables = Scenarios::variablesFor($this->tokens);
        $jars = [];
        $checks = [];

        foreach ($scenarios->correctnessOrder() as $key) {
            $scenario = $scenarios->get($key);
            $auth = $scenario['kind'] === 'mixed' ? 'token' : $scenario['auth'];
            $requests = $scenarios->requestsOf($key);
            $runs = [];

            foreach ($targets as $target) {
                $jar = $auth === 'session' ? ($jars[$target->name] ??= $this->login($target, $variables)) : null;
                $runs[$target->name] = $this->runChain($target, $requests, $variables, $auth, $jar);
            }

            foreach ($targets as $target) {
                if ($reference !== null && $target === $reference) {
                    continue;
                }

                $checks[] = ['scenario' => $key, 'target' => $target->name, ...$this->compare($runs[$target->name], $reference ? $runs[$reference->name] : null, $reference, $target, $auth)];
            }
        }

        return $checks;
    }

    /**
     * Send a scenario's requests in order; stop at the first unexpected response.
     *
     * @param  list<array<string, mixed>>  $requests
     * @param  array<string, mixed>  $variables
     * @return list<array{request: array<string, mixed>, response: ?Response, expected: bool}>
     */
    private function runChain(TargetProcess $target, array $requests, array $variables, string $auth, ?CookieJar $jar): array
    {
        $steps = [];

        foreach ($requests as $request) {
            try {
                $response = $this->send($target, $request, $variables, $auth, $jar);
            } catch (ConnectionException) {
                $steps[] = ['request' => $request, 'response' => null, 'expected' => false];

                break;
            }

            $expected = $this->isExpected($response, $request['check'], $auth);
            $steps[] = ['request' => $request, 'response' => $response, 'expected' => $expected];

            if (! $expected) {
                break;
            }

            foreach ($request['save'] ?? [] as $name => $path) {
                $variables[$name] = data_get($response->json(), $path);
            }
        }

        return $steps;
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $variables
     */
    private function send(TargetProcess $target, array $request, array $variables, string $auth, ?CookieJar $jar): Response
    {
        $http = Http::withoutVerifying()->timeout(30)->withHeaders(['Accept-Language' => 'en', 'Accept' => $auth === 'session' ? 'text/html' : 'application/json']);
        $bearer = isset($request['bearer']) ? Scenarios::render($request['bearer'], $variables) : ($auth === 'token' ? $variables['token'] : null);

        if ($bearer !== null) {
            $http = $http->withToken((string) $bearer);
        }

        $http = $jar !== null ? $http->withOptions(['cookies' => $jar]) : $http->withoutRedirecting();
        $url = $target->baseUrl.Scenarios::render($request['path'], $variables);
        $query = Scenarios::render($request['query'] ?? [], $variables);

        if (isset($request['multipart'])) {
            foreach ($request['multipart'] as $field => $filename) {
                $http = $http->attach($field, (string) base64_decode(self::RECEIPT_PNG), $filename, ['Content-Type' => 'image/png']);
            }

            return $http->post($url);
        }

        return $http->send($request['method'], $url, array_filter([
            'query' => $query ?: null,
            'json' => isset($request['body']) ? Scenarios::render($request['body'], $variables) : null,
        ]));
    }

    /**
     * @param  array{status: int, json?: string, html?: string}  $check
     */
    private function isExpected(Response $response, array $check, string $auth): bool
    {
        if ($response->status() !== $check['status']) {
            return false;
        }

        $finalUrl = (string) $response->effectiveUri();

        if ($auth === 'session' && preg_match('#/login(\?|$)#', $finalUrl) === 1) {
            return false;
        }

        if (isset($check['json']) && data_get($response->json(), $check['json']) === null) {
            return false;
        }

        return ! isset($check['html']) || str_contains($response->body(), $check['html']);
    }

    /**
     * @param  list<array{request: array<string, mixed>, response: ?Response, expected: bool}>  $run
     * @param  list<array{request: array<string, mixed>, response: ?Response, expected: bool}>|null  $referenceRun
     * @return array{status: string, detail: ?string}
     */
    private function compare(array $run, ?array $referenceRun, ?TargetProcess $reference, TargetProcess $target, string $auth): array
    {
        $failed = collect($run)->first(fn (array $step): bool => ! $step['expected']);

        if ($referenceRun === null) {
            return $failed === null ? ['status' => 'ok', 'detail' => null] : ['status' => 'error', 'detail' => $this->describe($failed)];
        }

        $referenceFailed = collect($referenceRun)->first(fn (array $step): bool => ! $step['expected']);

        if ($referenceFailed !== null) {
            return ['status' => 'error', 'detail' => 'the PHP reference failed: '.$this->describe($referenceFailed)];
        }

        if ($failed !== null && ($failed['response'] === null || in_array($failed['response']->status(), [404, 405, 501], true))) {
            return ['status' => 'not-ported', 'detail' => $this->describe($failed)];
        }

        if ($failed !== null) {
            return ['status' => 'mismatch', 'detail' => $this->describe($failed)];
        }

        $normalizer = new ParityNormalizer($reference->baseUrl, $target->baseUrl);

        foreach ($referenceRun as $index => $step) {
            if ($auth === 'session') {
                continue;
            }

            [$expected, $actual] = $normalizer->normalizePair(self::comparable($step['response']), self::comparable($run[$index]['response']));

            if ($expected !== $actual) {
                return ['status' => 'mismatch', 'detail' => "{$step['request']['method']} {$step['request']['path']}: differs at ".(self::firstDifference($expected, $actual) ?: 'the top level')];
            }
        }

        return ['status' => 'match', 'detail' => null];
    }

    /**
     * @param  array{request: array<string, mixed>, response: ?Response, expected: bool}  $step
     */
    private function describe(array $step): string
    {
        $request = "{$step['request']['method']} {$step['request']['path']}";

        return $step['response'] === null
            ? "{$request}: no connection"
            : "{$request}: status {$step['response']->status()}, expected {$step['request']['check']['status']}";
    }

    /**
     * @return array{status: int, content_type: string, location: ?string, body: mixed}
     */
    private static function comparable(?Response $response): array
    {
        if ($response === null) {
            return ['status' => 0, 'content_type' => '', 'location' => null, 'body' => null];
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        return [
            'status' => $response->status(),
            'content_type' => trim(explode(';', $contentType)[0]),
            'location' => $response->header('Location') ?: null,
            'body' => str_contains($contentType, 'json') ? $response->json() : (str_starts_with($contentType, 'text/') ? $response->body() : '<binary:'.strlen($response->body()).'>'),
        ];
    }

    private static function firstDifference(mixed $expected, mixed $actual, string $path = ''): ?string
    {
        if (is_array($expected) && is_array($actual)) {
            foreach (array_unique([...array_keys($expected), ...array_keys($actual)]) as $key) {
                $found = self::firstDifference($expected[$key] ?? null, $actual[$key] ?? null, ltrim("{$path}.{$key}", '.'));

                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        }

        return $expected === $actual ? null : $path;
    }

    /**
     * Scenarios the Rust edition does not serve yet, with the first open gap listed for them.
     *
     * @param  list<array{scenario: string, target: string, status: string, detail: ?string}>  $correctness
     * @return array<string, ?string>
     */
    private function notPorted(array $correctness, Scenarios $scenarios): array
    {
        $openGaps = array_column((new ReportWriter($this->directory))->openGapsAffectingBenchmark(), 'id');
        $notPorted = [];

        foreach ($correctness as $check) {
            if ($check['target'] === 'rust' && $check['status'] === 'not-ported') {
                $gaps = array_values(array_intersect($scenarios->get($check['scenario'])['gaps'] ?? [], $openGaps));
                $notPorted[$check['scenario']] = $gaps[0] ?? null;
            }
        }

        return $notPorted;
    }

    /**
     * Measure every scenario × concurrency × repetition on one target, one at a time.
     *
     * @param  list<int>  $concurrency
     * @param  array{targets: list<string>, window: int, warmup: int, mixed: int, repetitions: int}  $profile
     * @param  array<string, ?string>  $notPorted
     * @return list<array<string, mixed>>
     */
    private function loadPass(TargetProcess $target, Scenarios $scenarios, array $concurrency, array $profile, array $notPorted, TemplateDatabases $databases, ResourceSampler $sampler): array
    {
        $results = [];
        $keys = array_values(array_filter($scenarios->correctnessOrder(), fn (string $key): bool => $scenarios->get($key)['load'] ?? true));
        $databases->reset($target->edition());

        try {
            $target->start();

            if (! $target->waitUntilHealthy(60)) {
                $this->error("{$target->name} did not come up for the load pass.");
            }

            $this->warmUp($target, $scenarios, $keys, max($concurrency), $profile['warmup']);
            $dirty = false;
            $sessions = null;

            foreach ($keys as $key) {
                $scenario = $scenarios->get($key);

                foreach ($concurrency as $clients) {
                    for ($repetition = 1; $repetition <= $profile['repetitions']; $repetition++) {
                        if ($target->name === 'rust' && array_key_exists($key, $notPorted)) {
                            $results[] = self::emptyResult($key, $scenario['kind'], $target->name, $clients, $repetition, ['not-ported']);

                            continue;
                        }

                        if ($scenario['writes'] || $dirty) {
                            $this->resetFor($target, $databases);
                            $dirty = false;
                            $sessions = null;
                        }

                        if ($scenario['kind'] === 'web' && $sessions === null) {
                            $sessions = $this->signIn($target);
                        }

                        $window = $scenario['kind'] === 'mixed' ? $profile['mixed'] : $profile['window'];
                        $this->line("  {$key} c{$clients} r{$repetition} ({$window}s)");
                        $results[] = $this->runK6($target, $key, $scenario['kind'], $clients, $repetition, $window, $sessions, $sampler);
                        $dirty = $dirty || $scenario['writes'];
                    }
                }
            }
        } finally {
            $target->stop();
        }

        return $results;
    }

    /**
     * @param  list<string>  $keys
     */
    private function warmUp(TargetProcess $target, Scenarios $scenarios, array $keys, int $clients, int $seconds): void
    {
        $key = collect($keys)->first(fn (string $key): bool => $scenarios->get($key)['kind'] === 'api' && ! $scenarios->get($key)['writes']);

        if ($key === null || $seconds <= 0) {
            return;
        }

        Process::path(base_path('tests/Benchmark/k6'))
            ->env($this->k6Environment($target, $key, $clients, $seconds, null))
            ->timeout($seconds + 120)
            ->run(['k6', 'run', '--quiet', '--no-color', 'api.js']);
    }

    /**
     * Clone fresh databases; targets that keep connections open are restarted around the clone.
     */
    private function resetFor(TargetProcess $target, TemplateDatabases $databases): void
    {
        if ($target->keepsConnections()) {
            $target->stop();
            $databases->reset($target->edition());
            $target->start();
            $target->waitUntilHealthy(60);

            return;
        }

        $databases->reset($target->edition());
    }

    /**
     * Sign every workspace owner in once through login.js and return the sessions file.
     */
    private function signIn(TargetProcess $target): ?string
    {
        $file = "{$this->directory}/k6/{$target->name}/sessions.json";
        File::ensureDirectoryExists(dirname($file));

        Process::path(base_path('tests/Benchmark/k6'))
            ->env([...$this->k6Environment($target, null, 1, 0, null), 'SESSIONS_OUT' => $file])
            ->timeout(180)
            ->run(['k6', 'run', '--quiet', '--no-color', 'login.js']);

        return is_file($file) ? $file : null;
    }

    /**
     * Run k6 for one window while sampling resources every second, then read its summary export.
     *
     * @return array<string, mixed>
     */
    private function runK6(TargetProcess $target, string $key, string $kind, int $clients, int $repetition, int $seconds, ?string $sessions, ResourceSampler $sampler): array
    {
        $summary = "{$this->directory}/k6/{$target->name}/{$key}-c{$clients}-r{$repetition}.json";
        File::ensureDirectoryExists(dirname($summary));

        $process = Process::path(base_path('tests/Benchmark/k6'))
            ->env($this->k6Environment($target, $key, $clients, $seconds, $sessions))
            ->timeout($seconds + 180)
            ->start(['k6', 'run', '--quiet', '--no-color', '--summary-export', $summary, "{$kind}.js"]);

        $sampler->begin($target->name, $key, $clients, $target->pids());

        while ($process->running()) {
            $sampler->tick();
            Sleep::for(1)->second();
        }

        $process->wait();
        $resources = $sampler->finish();
        $metrics = json_decode((string) @file_get_contents($summary), true)['metrics'] ?? null;

        if (! is_array($metrics) || ! isset($metrics['bench_requests'])) {
            return [...self::emptyResult($key, $kind, $target->name, $clients, $repetition, ['no-summary']), ...$resources];
        }

        $requests = (int) Arr::get($metrics, 'bench_requests.count', 0);
        $errors = (int) Arr::get($metrics, 'bench_errors.count', 0);

        return [
            'scenario' => $key,
            'kind' => $kind,
            'edition' => $target->name,
            'concurrency' => $clients,
            'repetition' => $repetition,
            'rps' => round((float) Arr::get($metrics, 'bench_requests.rate', 0), 1),
            'latency_ms' => [
                'p50' => round((float) Arr::get($metrics, 'bench_latency.p(50)', Arr::get($metrics, 'bench_latency.med', 0)), 2),
                'p95' => round((float) Arr::get($metrics, 'bench_latency.p(95)', 0), 2),
                'p99' => round((float) Arr::get($metrics, 'bench_latency.p(99)', 0), 2),
            ],
            'requests' => $requests,
            'errors' => $errors,
            'error_rate' => $requests > 0 ? round($errors / $requests * 100, 2) : 0.0,
            ...$resources,
            'flags' => [],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function k6Environment(TargetProcess $target, ?string $key, int $clients, int $seconds, ?string $sessions): array
    {
        return array_filter([
            'TARGET_URL' => $target->baseUrl,
            'SCENARIO' => $key,
            'SCENARIOS_FILE' => $this->directory.'/k6/scenarios.json',
            'TOKENS_FILE' => $this->tokensPath,
            'SESSIONS_FILE' => $sessions,
            'VUS' => (string) $clients,
            'DURATION' => "{$seconds}s",
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Sign in through the login form with Laravel's CSRF token, for the correctness pass.
     *
     * @param  array<string, mixed>  $variables
     */
    private function login(TargetProcess $target, array $variables): CookieJar
    {
        $jar = new CookieJar;
        $client = fn (): PendingRequest => Http::withoutVerifying()->timeout(30)->withOptions(['cookies' => $jar])->withHeaders(['Accept' => 'text/html']);

        try {
            $page = $client()->get($target->baseUrl.'/login')->body();

            if (preg_match('/name="_token"\s+value="([^"]+)"/', $page, $match) === 1 || preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/', $page, $match) === 1) {
                $client()->asForm()->post($target->baseUrl.'/login', ['_token' => $match[1], 'email' => $variables['email'], 'password' => $variables['password']]);
            }
        } catch (ConnectionException) {
            // The scenario steps report the failure.
        }

        return $jar;
    }

    /**
     * @param  list<TargetProcess>  $targets
     * @return array<string, mixed>
     */
    private function conditions(array $targets, TemplateDatabases $databases, string $startedAt): array
    {
        $sysctl = fn (string $name): string => trim(Process::run(['sysctl', '-n', $name])->output());

        try {
            $postgres = $databases->serverInfo();
            $rowCounts = $databases->rowCounts(TemplateDatabases::databasesOf('php')['template']);
        } catch (Throwable) {
            $postgres = ['version' => 'unknown', 'settings' => []];
            $rowCounts = [];
        }

        $details = [];

        foreach ($targets as $target) {
            try {
                $details[$target->name] = $target->details();
            } catch (Throwable $exception) {
                $details[$target->name] = ['base_url' => $target->baseUrl, 'error' => $exception->getMessage()];
            }
        }

        return [
            'machine' => [
                'model' => $sysctl('hw.model'),
                'cpu' => $sysctl('machdep.cpu.brand_string'),
                'cores' => (int) $sysctl('hw.ncpu'),
                'ram_gb' => round((int) $sysctl('hw.memsize') / 1024 ** 3),
                'macos' => trim(Process::run(['sw_vers', '-productVersion'])->output()),
                'load_average_1m' => round(sys_getloadavg()[0] ?? 0, 2),
            ],
            'postgresql' => $postgres,
            'dataset' => ['scale' => $this->tokens['scale'] ?? null, 'anchor' => $this->tokens['anchor'] ?? null, 'row_counts' => $rowCounts],
            'targets' => $details,
            'k6' => trim(Process::run(['k6', 'version'])->output()),
            'started_at' => $startedAt,
            'finished_at' => now()->toIso8601String(),
            'source_fingerprint' => self::sourceFingerprint(),
        ];
    }

    /**
     * SHA-256 over the paths and contents of php/app/, rust/src/ and the migrations (no git needed).
     */
    private static function sourceFingerprint(): string
    {
        $context = hash_init('sha256');
        $projectRoot = dirname(base_path());

        foreach (['php/app', 'rust/src', 'php/database/migrations', 'rust/database'] as $directory) {
            if (! is_dir($projectRoot.'/'.$directory)) {
                continue;
            }

            $files = collect(File::allFiles($projectRoot.'/'.$directory))->map(fn ($file): string => $file->getPathname())->sort()->values();

            foreach ($files as $path) {
                hash_update($context, str_replace($projectRoot.'/', '', $path)."\0".file_get_contents($path)."\0");
            }
        }

        return hash_final($context);
    }

    /**
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private static function emptyResult(string $key, string $kind, string $target, int $clients, int $repetition, array $flags): array
    {
        return [
            'scenario' => $key,
            'kind' => $kind,
            'edition' => $target,
            'concurrency' => $clients,
            'repetition' => $repetition,
            'rps' => null,
            'latency_ms' => ['p50' => null, 'p95' => null, 'p99' => null],
            'requests' => 0,
            'errors' => 0,
            'error_rate' => 0.0,
            'cpu_avg_pct' => null,
            'rss_peak_mb' => null,
            'db_cpu_avg_pct' => null,
            'flags' => $flags,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function printSummary(array $results): void
    {
        $this->newLine();
        $this->info("Report: {$this->directory}/report.md");

        $headline = collect($results)->where('scenario', ReportWriter::HEADLINE_SCENARIO)
            ->map(fn (array $result): array => [$result['edition'], $result['concurrency'], $result['repetition'], $result['rps'] ?? '—', $result['latency_ms']['p95'] ?? '—', $result['error_rate'].'%', implode(', ', $result['flags'])]);

        if ($headline->isNotEmpty()) {
            $this->table(['Target', 'Clients', 'Rep', 'RPS', 'p95 ms', 'Errors', 'Flags'], $headline->all());
        }
    }

    /**
     * @param  list<string>  $problems
     */
    private function refuse(array $problems): int
    {
        $this->error('Preflight failed:');

        foreach ($problems as $problem) {
            $this->line("  - {$problem}");
        }

        return self::PREFLIGHT_FAILED;
    }

    /**
     * @return list<string>
     */
    private function listOption(string $name): array
    {
        $value = implode(',', (array) $this->option($name));

        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $item): bool => $item !== ''));
    }
}
