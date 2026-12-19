<?php

namespace App\Support\Benchmark\Exceptions;

use App\Support\Benchmark\DatabaseGuard;
use RuntimeException;

/**
 * Thrown before the benchmark writes to a database that is not a bench database.
 */
class UnsafeBenchmarkDatabase extends RuntimeException
{
    public static function named(string $database): self
    {
        return new self("Refusing to write to database [{$database}]: only names matching ".DatabaseGuard::PATTERN.' are allowed.');
    }
}
