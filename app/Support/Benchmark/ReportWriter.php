<?php

namespace App\Support\Benchmark;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Writes results.json, conditions.json and report.md for one benchmark run (spec 008,
 * contracts/benchmark.md "Output folder"). The report has nine fixed sections, written from the data.
 *
 * A run is an array with: run_id, profile, targets, concurrency, valid, debug_targets, results,
 * correctness, not_ported and conditions. Each result follows the results.json shape.
 */
class ReportWriter
{
    public const HEADLINE_SCENARIO = 'mixed.daily-use';

    public const HIGH_VARIANCE = 0.10;

    private const LABELS = ['php-classic' => 'PHP classic', 'php-worker' => 'PHP worker', 'rust' => 'Rust'];

    public function __construct(
        private string $directory,
        private ?string $parityGapsPath = null,
    ) {
        $this->parityGapsPath ??= base_path('specs/008-php-rust-benchmark/parity-gaps.md');
    }

    /**
     * Write the three files and return the results with their final flags.
     *
     * @param  array<string, mixed>  $run
     * @return list<array<string, mixed>>
     */
    public function write(array $run): array
    {
        $results = self::withFlags($run['results'], (bool) ($run['valid'] ?? true), $run['debug_targets'] ?? []);
        $run['results'] = $results;

        File::ensureDirectoryExists($this->directory);

        $previous = $this->previousResults((string) $run['run_id']);

        File::put($this->directory.'/results.json', json_encode([
            'run_id' => $run['run_id'],
            'profile' => $run['profile'],
            'valid' => (bool) ($run['valid'] ?? true),
            'headline' => ['scenario' => self::HEADLINE_SCENARIO, 'metrics' => ['rps', 'latency_ms.p95']],
            'results' => $results,
            'not_ported' => $run['not_ported'] ?? [],
            'correctness' => $run['correctness'] ?? [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        File::put($this->directory.'/conditions.json', json_encode($run['conditions'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        File::put($this->directory.'/report.md', $this->markdown($run, $previous));

        return $results;
    }

    /**
     * Add the errors, high-variance and debug flags; not-ported is set by the runner.
     *
     * @param  list<array<string, mixed>>  $results
     * @param  list<string>  $debugTargets
     * @return list<array<string, mixed>>
     */
    public static function withFlags(array $results, bool $valid, array $debugTargets): array
    {
        $groups = collect($results)->groupBy(fn (array $result): string => "{$result['scenario']}|{$result['edition']}|{$result['concurrency']}");
        $unstable = $groups->filter(function (Collection $group): bool {
            $rates = $group->pluck('rps')->filter(fn (mixed $rps): bool => is_numeric($rps))->values();

            if ($rates->count() < 2 || (float) $rates->median() <= 0) {
                return false;
            }

            return ($rates->max() - $rates->min()) / $rates->median() > self::HIGH_VARIANCE;
        })->keys()->all();

        return array_map(function (array $result) use ($unstable, $valid, $debugTargets): array {
            $flags = $result['flags'] ?? [];

            if (($result['errors'] ?? 0) > 0) {
                $flags[] = 'errors';
            }

            if (in_array("{$result['scenario']}|{$result['edition']}|{$result['concurrency']}", $unstable, true)) {
                $flags[] = 'high-variance';
            }

            if (! $valid && in_array($result['edition'], $debugTargets, true)) {
                $flags[] = 'debug';
            }

            $result['flags'] = array_values(array_unique($flags));

            return $result;
        }, $results);
    }

    /**
     * Open parity gaps that affect the benchmark, from parity-gaps.md.
     *
     * @return list<array{id: string, spec_ref: string, reason: string, status: string, affects_benchmark: string}>
     */
    public function openGapsAffectingBenchmark(): array
    {
        if (! is_file((string) $this->parityGapsPath)) {
            return [];
        }

        $gaps = [];

        foreach (preg_split('/\R/', (string) file_get_contents((string) $this->parityGapsPath)) ?: [] as $line) {
            if (! str_starts_with(trim($line), '| PG-')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim(trim($line), '|')));
            [$id, $specRef, $reason, $status, $affects] = array_pad($cells, 5, '');

            if (strtolower($status) !== 'closed' && str_starts_with(strtolower($affects), 'yes')) {
                $gaps[] = ['id' => $id, 'spec_ref' => $specRef, 'reason' => $reason, 'status' => $status, 'affects_benchmark' => $affects];
            }
        }

        return $gaps;
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  array{run_id: string, results: list<array<string, mixed>>}|null  $previous
     */
    private function markdown(array $run, ?array $previous): string
    {
        $results = collect($run['results']);
        $targets = $run['targets'];

        $sections = [
            "# Benchmark report {$run['run_id']}",
            "Profile `{$run['profile']}`, targets ".implode(', ', array_map(fn (string $target): string => "`{$target}`", $targets)).', concurrency '.implode(', ', $run['concurrency']).'.',
            "## 1. Verdict\n\n".$this->verdict($run, $results),
            "## 2. Run conditions\n\n".$this->conditionsSummary($run['conditions'] ?? []),
            "## 3. Headline table\n\n".$this->headlineTable($results, $targets)."\n\n".$this->driftLine($results, $previous),
            "## 4. Per-endpoint tables\n\n### API\n\n".$this->endpointTable($results, $targets, 'api')."\n\n### Web\n\n".$this->endpointTable($results, $targets, 'web'),
            "## 5. Resources\n\n".$this->resourcesTable($results, $targets),
            "## 6. Correctness\n\n".$this->correctness($run['correctness'] ?? []),
            "## 7. Not ported\n\n".$this->notPorted($run['not_ported'] ?? []),
            "## 8. Flags\n\n".$this->flags($results, $run),
            "## 9. Caveats\n\n".$this->caveats($run),
        ];

        return implode("\n\n", $sections)."\n";
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  Collection<int, array<string, mixed>>  $results
     */
    private function verdict(array $run, Collection $results): string
    {
        $prefix = ($run['valid'] ?? true) ? '' : '**NOT VALID** (run with --allow-debug on a debug build). ';
        $reference = in_array('php-classic', $run['targets'], true) ? 'php-classic' : 'php-worker';
        $candidate = in_array('rust', $run['targets'], true) ? 'rust' : 'php-worker';

        $clients = collect($run['concurrency'])->sortDesc()->first(fn (int $level): bool => $this->median($results, self::HEADLINE_SCENARIO, $candidate, $level) !== null
            && $this->median($results, self::HEADLINE_SCENARIO, $reference, $level) !== null);

        if ($clients === null || $candidate === $reference) {
            return $prefix.'No verdict: '.self::HEADLINE_SCENARIO.' was not measured on both '.self::label($candidate).' and '.self::label($reference).'.';
        }

        $ours = $this->median($results, self::HEADLINE_SCENARIO, $candidate, $clients);
        $theirs = $this->median($results, self::HEADLINE_SCENARIO, $reference, $clients);

        return $prefix.sprintf(
            '%s served %s the mixed-workload RPS of %s at %d clients, p95 %s vs %s.',
            self::label($candidate),
            self::ratio($ours['rps'], $theirs['rps']),
            self::label($reference),
            $clients,
            self::milliseconds($ours['p95']),
            self::milliseconds($theirs['p95']),
        );
    }

    /**
     * @param  array<string, mixed>  $conditions
     */
    private function conditionsSummary(array $conditions): string
    {
        $machine = $conditions['machine'] ?? [];
        $lines = [
            '- Machine: '.implode(', ', array_filter([$machine['model'] ?? null, $machine['cpu'] ?? null, isset($machine['cores']) ? "{$machine['cores']} cores" : null, isset($machine['ram_gb']) ? "{$machine['ram_gb']} GB RAM" : null, isset($machine['macos']) ? "macOS {$machine['macos']}" : null])),
            '- PostgreSQL: '.($conditions['postgresql']['version'] ?? 'unknown'),
            '- Dataset: scale '.($conditions['dataset']['scale'] ?? '?').', '.number_format((int) ($conditions['dataset']['row_counts']['transactions'] ?? 0)).' transactions, '.number_format((int) ($conditions['dataset']['row_counts']['debts'] ?? 0)).' debts',
            '- k6: '.($conditions['k6'] ?? 'unknown'),
            '- Started '.($conditions['started_at'] ?? '?').', finished '.($conditions['finished_at'] ?? '?'),
            '- Source fingerprint: `'.($conditions['source_fingerprint'] ?? '?').'`',
        ];

        foreach ($conditions['targets'] ?? [] as $name => $target) {
            $lines[] = "- `{$name}`: ".implode(', ', array_filter([
                $target['serving_mode'] ?? null,
                $target['framework'] ?? null,
                isset($target['php']) ? "PHP {$target['php']}" : null,
                $target['rustc'] ?? null,
                isset($target['build_profile']) ? "{$target['build_profile']} build" : null,
            ]));
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  list<string>  $targets
     */
    private function headlineTable(Collection $results, array $targets): string
    {
        $rows = ['| Target | Clients | RPS | p50 | p95 | p99 | Error rate | CPU % | RSS MB |', '| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |'];

        foreach ($targets as $target) {
            foreach ($results->where('scenario', self::HEADLINE_SCENARIO)->where('edition', $target)->groupBy('concurrency') as $concurrency => $group) {
                $result = $group->first();
                $median = $this->median($results, self::HEADLINE_SCENARIO, $target, (int) $concurrency);

                $rows[] = '| '.self::label($target)." | {$concurrency} | ".($median ? self::number($median['rps']) : '—')
                    .' | '.self::milliseconds($result['latency_ms']['p50'] ?? null)
                    .' | '.self::milliseconds($median['p95'] ?? null)
                    .' | '.self::milliseconds($result['latency_ms']['p99'] ?? null)
                    .' | '.self::percent($result['error_rate'] ?? null)
                    .' | '.self::number($result['cpu_avg_pct'] ?? null)
                    .' | '.self::number($result['rss_peak_mb'] ?? null).' |';
            }
        }

        return count($rows) === 2 ? '_'.self::HEADLINE_SCENARIO.' was not measured._' : implode("\n", $rows);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  array{run_id: string, results: list<array<string, mixed>>}|null  $previous
     */
    private function driftLine(Collection $results, ?array $previous): string
    {
        if ($previous === null) {
            return 'Drift: no previous run in this folder to compare with.';
        }

        $before = collect($previous['results']);
        $parts = [];

        foreach ($results->where('scenario', self::HEADLINE_SCENARIO)->groupBy(fn (array $result): string => "{$result['edition']}|{$result['concurrency']}") as $key => $group) {
            [$target, $concurrency] = explode('|', $key);
            $now = $this->median($results, self::HEADLINE_SCENARIO, $target, (int) $concurrency);
            $then = $this->median($before, self::HEADLINE_SCENARIO, $target, (int) $concurrency);

            if ($now !== null && $then !== null) {
                $parts[] = self::label($target)." c{$concurrency}: RPS ".self::change($now['rps'], $then['rps']).', p95 '.self::change($now['p95'], $then['p95']);
            }
        }

        return "Drift vs previous run {$previous['run_id']}: ".($parts === [] ? 'no common headline measurements.' : implode('; ', $parts).'.');
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  list<string>  $targets
     */
    private function endpointTable(Collection $results, array $targets, string $kind): string
    {
        $scenarioResults = $results->where('kind', $kind);

        if ($scenarioResults->isEmpty()) {
            return "_No {$kind} scenarios in this run._";
        }

        $header = ['Scenario', 'Clients'];

        foreach ($targets as $target) {
            array_push($header, self::label($target).' RPS', self::label($target).' p95');
        }

        $comparisons = array_values(array_filter(['php-classic', 'php-worker'], fn (string $target): bool => in_array($target, $targets, true) && in_array('rust', $targets, true)));

        foreach ($comparisons as $reference) {
            array_push($header, 'Rust ÷ '.self::label($reference).' RPS', 'Rust ÷ '.self::label($reference).' p95');
        }

        $rows = ['| '.implode(' | ', $header).' |', '| '.implode(' | ', array_merge(['---'], array_fill(0, count($header) - 1, '---:'))).' |'];

        foreach ($scenarioResults->groupBy(fn (array $result): string => "{$result['scenario']}|{$result['concurrency']}") as $key => $group) {
            [$scenario, $concurrency] = explode('|', $key);
            $cells = ["`{$scenario}`", $concurrency];
            $medians = [];

            foreach ($targets as $target) {
                $result = $group->firstWhere('edition', $target);
                $medians[$target] = $this->median($results, $scenario, $target, (int) $concurrency);

                if ($result !== null && in_array('not-ported', $result['flags'] ?? [], true)) {
                    array_push($cells, 'not ported', '—');
                } else {
                    array_push($cells, self::number($medians[$target]['rps'] ?? null), self::milliseconds($medians[$target]['p95'] ?? null));
                }
            }

            foreach ($comparisons as $reference) {
                array_push(
                    $cells,
                    self::ratio($medians['rust']['rps'] ?? null, $medians[$reference]['rps'] ?? null),
                    self::ratio($medians['rust']['p95'] ?? null, $medians[$reference]['p95'] ?? null),
                );
            }

            $rows[] = '| '.implode(' | ', $cells).' |';
        }

        return implode("\n", $rows);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  list<string>  $targets
     */
    private function resourcesTable(Collection $results, array $targets): string
    {
        $rows = ['| Target | Peak RSS MB | Average CPU % | PostgreSQL average CPU % |', '| --- | ---: | ---: | ---: |'];

        foreach ($targets as $target) {
            $measured = $results->where('edition', $target)->filter(fn (array $result): bool => $result['cpu_avg_pct'] !== null);

            $rows[] = '| '.self::label($target).' | '.self::number($measured->max('rss_peak_mb')).' | '.self::number($measured->avg('cpu_avg_pct')).' | '.self::number($measured->avg('db_cpu_avg_pct')).' |';
        }

        return implode("\n", $rows)."\n\nCPU is `ps` %CPU of the target's process tree (100 = one core). PostgreSQL is sampled separately and not included in the target totals.";
    }

    /**
     * @param  list<array{scenario: string, target: string, status: string, detail?: ?string}>  $correctness
     */
    private function correctness(array $correctness): string
    {
        if ($correctness === []) {
            return '_The correctness pass did not run._';
        }

        $counts = collect($correctness)->countBy('status')->sortKeys()->map(fn (int $count, string $status): string => "{$count} {$status}")->implode(', ');
        $lines = ['Compared '.count($correctness).' scenario × target pairs with the parity rules: '.$counts.'.'];

        foreach ($correctness as $check) {
            if ($check['status'] !== 'match') {
                $lines[] = "- `{$check['scenario']}` on ".self::label($check['target']).": {$check['status']}".(! empty($check['detail']) ? ' — '.$check['detail'] : '');
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{scenario: string, gap: ?string}>  $notPorted
     */
    private function notPorted(array $notPorted): string
    {
        $gaps = $this->openGapsAffectingBenchmark();
        $lines = [];

        if ($gaps !== []) {
            $lines[] = 'Open parity gaps that affect the benchmark (parity-gaps.md):';
            $lines[] = '';
            $lines[] = '| Gap | Spec ref | Reason |';
            $lines[] = '| --- | --- | --- |';

            foreach ($gaps as $gap) {
                $lines[] = "| {$gap['id']} | {$gap['spec_ref']} | {$gap['reason']} |";
            }

            $lines[] = '';
        }

        $lines[] = $notPorted === []
            ? 'No scenario was skipped as not ported.'
            : 'Scenarios not measured on the Rust edition: '.implode(', ', array_map(fn (array $item): string => "`{$item['scenario']}`".($item['gap'] ? " ({$item['gap']})" : ''), $notPorted)).'.';

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  array<string, mixed>  $run
     */
    private function flags(Collection $results, array $run): string
    {
        $lines = [];

        if (! ($run['valid'] ?? true)) {
            $lines[] = '- **NOT VALID**: debug builds were allowed for '.implode(', ', $run['debug_targets'] ?? []).'.';
        }

        foreach ($run['notes'] ?? [] as $note) {
            $lines[] = "- {$note}";
        }

        foreach (['errors' => 'Errors (wrong responses count)', 'high-variance' => 'High variance (more than 10% between repetitions)', 'not-ported' => 'Not ported', 'no-summary' => 'No measurement (k6 wrote no summary)'] as $flag => $title) {
            $flagged = $results->filter(fn (array $result): bool => in_array($flag, $result['flags'], true));

            if ($flagged->isNotEmpty()) {
                $lines[] = "- {$title}: ".$flagged->map(fn (array $result): string => "`{$result['scenario']}` ".self::label($result['edition'])." c{$result['concurrency']} r{$result['repetition']}"
                    .($flag === 'errors' ? ' ('.$result['errors'].' of '.$result['requests'].')' : ''))->implode(', ').'.';
            }
        }

        return $lines === [] ? 'No flags.' : implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function caveats(array $run): string
    {
        $conditions = $run['conditions'] ?? [];
        $framework = $conditions['targets']['rust']['framework'] ?? 'laravel-rust 0.2';

        return implode("\n", [
            '- Single machine: k6, the targets and PostgreSQL share the CPU, and requests go over the local network only.',
            '- Dataset scale '.($conditions['dataset']['scale'] ?? 1).'; larger datasets can change the ratios.',
            "- The Rust edition runs on a beta framework ({$framework}).",
            '- php-classic (Herd PHP-FPM) and php-worker (FrankenPHP) embed different PHP builds; see the run conditions.',
            '- CPU is a `ps` average per sample, not a precise profile.',
        ]);
    }

    /**
     * The median RPS and p95 of one scenario × target × concurrency over its repetitions.
     *
     * @param  Collection<int, array<string, mixed>>  $results
     * @return array{rps: float, p95: float|null}|null
     */
    private function median(Collection $results, string $scenario, string $target, int $concurrency): ?array
    {
        $group = $results->where('scenario', $scenario)->where('edition', $target)->where('concurrency', $concurrency)
            ->filter(fn (array $result): bool => is_numeric($result['rps'] ?? null) && ! in_array('not-ported', $result['flags'] ?? [], true));

        if ($group->isEmpty()) {
            return null;
        }

        return [
            'rps' => (float) $group->pluck('rps')->median(),
            'p95' => $group->pluck('latency_ms.p95')->filter(fn (mixed $value): bool => is_numeric($value))->median(),
        ];
    }

    /**
     * The results of the latest earlier run in the same parent folder, for the drift line.
     *
     * @return array{run_id: string, results: list<array<string, mixed>>}|null
     */
    private function previousResults(string $runId): ?array
    {
        $earlier = collect(File::directories(dirname($this->directory)))
            ->map(fn (string $path): string => basename($path))
            ->filter(fn (string $name): bool => $name < $runId && is_file(dirname($this->directory)."/{$name}/results.json"))
            ->sort()
            ->last();

        if ($earlier === null) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents(dirname($this->directory)."/{$earlier}/results.json"), true);

        return is_array($decoded) ? ['run_id' => (string) ($decoded['run_id'] ?? $earlier), 'results' => $decoded['results'] ?? []] : null;
    }

    private static function label(string $target): string
    {
        return self::LABELS[$target] ?? $target;
    }

    private static function ratio(float|int|null $value, float|int|null $reference): string
    {
        if ($value === null || $reference === null || (float) $reference === 0.0) {
            return '—';
        }

        $ratio = $value / $reference;

        return number_format($ratio, $ratio < 0.1 ? 3 : 1).'×';
    }

    private static function change(float|int|null $now, float|int|null $then): string
    {
        if ($now === null || $then === null || (float) $then === 0.0) {
            return '—';
        }

        $percent = ($now - $then) / $then * 100;

        return ($percent >= 0 ? '+' : '−').number_format(abs($percent), 1).'%';
    }

    private static function milliseconds(float|int|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        return ($value >= 10 ? number_format($value) : number_format($value, 1)).' ms';
    }

    private static function number(float|int|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        return $value >= 100 ? number_format($value) : number_format($value, 1);
    }

    private static function percent(float|int|null $value): string
    {
        return $value === null ? '—' : number_format($value, 2).'%';
    }
}
