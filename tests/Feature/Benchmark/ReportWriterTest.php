<?php

use App\Support\Benchmark\ReportWriter;
use Illuminate\Support\Facades\File;

/**
 * One results.json record with the given numbers.
 *
 * @param  list<string>  $flags
 * @return array<string, mixed>
 */
function benchResult(string $scenario, string $edition, int $concurrency, ?float $rps, ?float $p95, int $repetition = 1, int $errors = 0, array $flags = []): array
{
    return [
        'scenario' => $scenario,
        'kind' => explode('.', $scenario)[0],
        'edition' => $edition,
        'concurrency' => $concurrency,
        'repetition' => $repetition,
        'rps' => $rps,
        'latency_ms' => ['p50' => $p95 !== null ? $p95 / 2 : null, 'p95' => $p95, 'p99' => $p95 !== null ? $p95 * 2 : null],
        'requests' => $rps !== null ? (int) ($rps * 4) : 0,
        'errors' => $errors,
        'error_rate' => $rps ? round($errors / ($rps * 4) * 100, 2) : 0,
        'cpu_avg_pct' => $rps !== null ? 150.0 : null,
        'rss_peak_mb' => $rps !== null ? 80.0 : null,
        'db_cpu_avg_pct' => $rps !== null ? 40.0 : null,
        'flags' => $flags,
    ];
}

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/financly-report-'.getmypid().'-'.uniqid();
    $this->gaps = $this->root.'/parity-gaps.md';

    File::ensureDirectoryExists($this->root.'/20261204-100000');
    File::put($this->root.'/20261204-100000/results.json', json_encode([
        'run_id' => '20261204-100000',
        'results' => [benchResult('mixed.daily-use', 'rust', 10, 1000, 10), benchResult('mixed.daily-use', 'php-classic', 10, 100, 100)],
    ]));
    File::put($this->gaps, implode("\n", [
        '| ID | Spec ref | Reason | Status | Affects benchmark | Closed by |',
        '| --- | --- | --- | --- | --- | --- |',
        '| PG-2FA | 003: two-factor | Not built | open | no (bench users have 2FA off) | T051 |',
        '| PG-TOKENS | 003: Sanctum tokens | No token table | open | yes (every API scenario) | T053 |',
        '| PG-I18N | 003–007: Arabic | No translator | closed | yes (web screens) | T031 |',
    ]));

    $this->run = [
        'run_id' => '20261204-120000',
        'profile' => 'full',
        'targets' => ['php-classic', 'rust'],
        'concurrency' => [1, 10],
        'valid' => true,
        'debug_targets' => [],
        'results' => [
            benchResult('mixed.daily-use', 'rust', 10, 1100, 9),
            benchResult('mixed.daily-use', 'php-classic', 10, 100, 90),
            benchResult('mixed.daily-use', 'rust', 1, 300, 3),
            benchResult('mixed.daily-use', 'php-classic', 1, 50, 20),
            benchResult('api.me', 'rust', 10, 4000, 2, repetition: 1),
            benchResult('api.me', 'rust', 10, 3000, 2, repetition: 2),
            benchResult('api.me', 'php-classic', 10, 1000, 8, errors: 3),
            benchResult('web.dashboard', 'php-classic', 10, 50, 200),
            benchResult('web.dashboard', 'rust', 10, null, null, flags: ['not-ported']),
        ],
        'correctness' => [
            ['scenario' => 'api.me', 'target' => 'rust', 'status' => 'match', 'detail' => null],
            ['scenario' => 'web.dashboard', 'target' => 'rust', 'status' => 'not-ported', 'detail' => 'Rust answered 404'],
        ],
        'not_ported' => [['scenario' => 'web.dashboard', 'gap' => 'PG-I18N']],
        'conditions' => ['dataset' => ['scale' => 1, 'row_counts' => ['transactions' => 100000, 'debts' => 1000]]],
    ];
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('writes the nine report sections in order', function () {
    (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    $report = file_get_contents($this->root.'/20261204-120000/report.md');
    $positions = array_map(fn (string $heading): int|false => strpos($report, $heading), [
        '## 1. Verdict', '## 2. Run conditions', '## 3. Headline table', '## 4. Per-endpoint tables',
        '## 5. Resources', '## 6. Correctness', '## 7. Not ported', '## 8. Flags', '## 9. Caveats',
    ]);

    expect($positions)->not->toContain(false)
        ->and($positions)->toBe(collect($positions)->sort()->values()->all());
});

it('writes the verdict from the headline data at the highest common concurrency', function () {
    (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    expect(file_get_contents($this->root.'/20261204-120000/report.md'))
        ->toContain('Rust served 11.0× the mixed-workload RPS of PHP classic at 10 clients, p95 9.0 ms vs 90 ms.');
});

it('adds Rust ÷ PHP ratio columns to the per-endpoint tables, using the median of the repetitions', function () {
    (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    $report = file_get_contents($this->root.'/20261204-120000/report.md');

    expect($report)->toContain('Rust ÷ PHP classic RPS')
        ->and($report)->toContain('| `api.me` | 10 | 1,000 | 8.0 ms | 3,500 | 2.0 ms | 3.5× | 0.3× |')
        ->and($report)->toContain('| `web.dashboard` | 10 | 50.0 | 200 ms | not ported | — |');
});

it('lists the open gaps that affect the benchmark and the scenarios not ported', function () {
    (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    $section = str(file_get_contents($this->root.'/20261204-120000/report.md'))->between('## 7. Not ported', '## 8. Flags')->toString();

    expect($section)->toContain('| PG-TOKENS |')
        ->not->toContain('PG-2FA')
        ->not->toContain('| PG-I18N |')
        ->toContain('`web.dashboard` (PG-I18N)');
});

it('flags errors and high variance between repetitions in the report and in results.json', function () {
    $results = (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    $flags = collect($results)->mapWithKeys(fn (array $result): array => ["{$result['scenario']} {$result['edition']} r{$result['repetition']}" => $result['flags']]);
    $section = str(file_get_contents($this->root.'/20261204-120000/report.md'))->between('## 8. Flags', '## 9. Caveats')->toString();

    expect($flags['api.me php-classic r1'])->toBe(['errors'])
        ->and($flags['api.me rust r1'])->toBe(['high-variance'])
        ->and($flags['api.me rust r2'])->toBe(['high-variance'])
        ->and($flags['mixed.daily-use rust r1'])->toBe([])
        ->and(json_decode(file_get_contents($this->root.'/20261204-120000/results.json'), true)['results'][6]['flags'])->toBe(['errors'])
        ->and($section)->toContain('`api.me` PHP classic c10 r1 (3 of 4000)')
        ->toContain('High variance');
});

it('shows the drift of the headline metrics against the previous run in the same folder', function () {
    (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write($this->run);

    expect(file_get_contents($this->root.'/20261204-120000/report.md'))
        ->toContain('Drift vs previous run 20261204-100000: Rust c10: RPS +10.0%, p95 −10.0%; PHP classic c10: RPS +0.0%, p95 −10.0%.');
});

it('stamps a run on a debug build as not valid', function () {
    $results = (new ReportWriter($this->root.'/20261204-120000', $this->gaps))->write([...$this->run, 'valid' => false, 'debug_targets' => ['rust']]);

    expect(file_get_contents($this->root.'/20261204-120000/report.md'))->toContain('**NOT VALID**')
        ->and($results[0]['flags'])->toBe(['debug'])
        ->and(json_decode(file_get_contents($this->root.'/20261204-120000/results.json'), true)['valid'])->toBeFalse();
});
