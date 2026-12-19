<?php

use App\Support\Benchmark\DatabaseGuard;
use App\Support\Benchmark\Exceptions\UnsafeBenchmarkDatabase;

it('refuses databases that are not bench databases', function (string $database) {
    expect(fn () => DatabaseGuard::ensure($database))->toThrow(UnsafeBenchmarkDatabase::class);
})->with(['financly', 'financly_rust', 'financly_testing', 'financly_bench_', 'financly_bench_PHP', 'financly_bench_php; drop database financly', 'x_financly_bench_php']);

it('accepts bench databases', function (string $database) {
    expect(DatabaseGuard::ensure($database))->toBe($database);
})->with(['financly_bench_php', 'financly_bench_rust', 'financly_bench_php_template']);
