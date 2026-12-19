<?php

namespace App\Support\Benchmark;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Samples CPU and memory of a target's process tree, and PostgreSQL separately, once per tick
 * (the runner ticks every second while k6 runs), and appends the rows to resources.csv (research R14).
 *
 * CPU is `ps` %CPU summed over the tree, in % of one core; RSS is summed in MB.
 */
class ResourceSampler
{
    public const HEADER = 'timestamp,target,scenario,concurrency,cpu_pct,rss_mb,db_cpu_pct';

    /**
     * @var array{target: string, scenario: string, concurrency: int, roots: list<int>, databaseRoots: list<int>}|null
     */
    private ?array $window = null;

    /**
     * @var list<array{cpu_pct: float, rss_mb: float, db_cpu_pct: float}>
     */
    private array $samples = [];

    public function __construct(private string $csvPath)
    {
        if (! is_file($csvPath)) {
            File::ensureDirectoryExists(dirname($csvPath));
            File::put($csvPath, self::HEADER."\n");
        }
    }

    /**
     * @param  list<int>  $roots  the target's root process IDs; their descendants are included
     */
    public function begin(string $target, string $scenario, int $concurrency, array $roots): void
    {
        $this->window = [
            'target' => $target,
            'scenario' => $scenario,
            'concurrency' => $concurrency,
            'roots' => $roots,
            'databaseRoots' => self::integers(Process::run(['pgrep', '-x', 'postgres'])->output()),
        ];
        $this->samples = [];
    }

    /**
     * Take one sample of the current window and append it to resources.csv.
     *
     * @return array{cpu_pct: float, rss_mb: float, db_cpu_pct: float}|null
     */
    public function tick(): ?array
    {
        if ($this->window === null) {
            return null;
        }

        $table = self::processTable(Process::run(['ps', '-axo', 'pid=,ppid=,rss=,%cpu='])->output());
        $target = self::treeTotals($table, $this->window['roots']);
        $database = self::treeTotals($table, $this->window['databaseRoots']);

        $sample = [
            'cpu_pct' => round($target['cpu'], 1),
            'rss_mb' => round($target['rss_kb'] / 1024, 1),
            'db_cpu_pct' => round($database['cpu'], 1),
        ];

        $this->samples[] = $sample;

        File::append($this->csvPath, implode(',', [
            now()->toIso8601String(),
            $this->window['target'],
            $this->window['scenario'],
            $this->window['concurrency'],
            $sample['cpu_pct'],
            $sample['rss_mb'],
            $sample['db_cpu_pct'],
        ])."\n");

        return $sample;
    }

    /**
     * Close the window: average CPU, peak RSS and average database CPU over its samples.
     *
     * @return array{cpu_avg_pct: float|null, rss_peak_mb: float|null, db_cpu_avg_pct: float|null}
     */
    public function finish(): array
    {
        $samples = $this->samples;
        $this->window = null;
        $this->samples = [];

        if ($samples === []) {
            return ['cpu_avg_pct' => null, 'rss_peak_mb' => null, 'db_cpu_avg_pct' => null];
        }

        return [
            'cpu_avg_pct' => round(array_sum(array_column($samples, 'cpu_pct')) / count($samples), 1),
            'rss_peak_mb' => max(array_column($samples, 'rss_mb')),
            'db_cpu_avg_pct' => round(array_sum(array_column($samples, 'db_cpu_pct')) / count($samples), 1),
        ];
    }

    /**
     * @return array<int, array{ppid: int, rss_kb: int, cpu: float}>
     */
    public static function processTable(string $psOutput): array
    {
        $table = [];

        foreach (preg_split('/\R/', trim($psOutput)) ?: [] as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            if (count($columns) >= 4 && ctype_digit($columns[0])) {
                $table[(int) $columns[0]] = ['ppid' => (int) $columns[1], 'rss_kb' => (int) $columns[2], 'cpu' => (float) str_replace(',', '.', $columns[3])];
            }
        }

        return $table;
    }

    /**
     * CPU and RSS summed over the given roots and all their descendants, each process counted once.
     *
     * @param  array<int, array{ppid: int, rss_kb: int, cpu: float}>  $table
     * @param  list<int>  $roots
     * @return array{cpu: float, rss_kb: int}
     */
    public static function treeTotals(array $table, array $roots): array
    {
        $children = [];

        foreach ($table as $pid => $process) {
            $children[$process['ppid']][] = $pid;
        }

        $seen = [];
        $queue = array_values(array_filter($roots, fn (int $pid): bool => isset($table[$pid])));

        while ($queue !== []) {
            $pid = array_shift($queue);

            if (isset($seen[$pid])) {
                continue;
            }

            $seen[$pid] = true;
            array_push($queue, ...($children[$pid] ?? []));
        }

        $cpu = 0.0;
        $rss = 0;

        foreach (array_keys($seen) as $pid) {
            $cpu += $table[$pid]['cpu'];
            $rss += $table[$pid]['rss_kb'];
        }

        return ['cpu' => $cpu, 'rss_kb' => $rss];
    }

    /**
     * @return list<int>
     */
    private static function integers(string $output): array
    {
        return array_values(array_map('intval', array_filter(preg_split('/\s+/', trim($output)) ?: [], 'ctype_digit')));
    }
}
