<?php

namespace App\Support\Benchmark;

use App\Support\Benchmark\Exceptions\UnsafeBenchmarkDatabase;

/**
 * The only databases the benchmark may drop, create, migrate or seed (spec 008, data-model.md "Guard").
 * The working databases `financly` and `financly_rust` and the test database never match.
 */
final class DatabaseGuard
{
    public const PATTERN = '/^financly_bench_[a-z_]+$/';

    public static function allows(string $database): bool
    {
        return preg_match(self::PATTERN, $database) === 1;
    }

    /**
     * Return the name unchanged when it is a bench database, and throw otherwise.
     *
     * @throws UnsafeBenchmarkDatabase
     */
    public static function ensure(string $database): string
    {
        if (! self::allows($database)) {
            throw UnsafeBenchmarkDatabase::named($database);
        }

        return $database;
    }
}
