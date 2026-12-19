<?php

namespace App\Support\Benchmark;

/**
 * Reduces a `pg_dump --schema-only` dump to the lines that describe the schema, so dumps of two
 * databases can be compared (spec 008, data-model.md "Schema parity").
 */
final class SchemaNormalizer
{
    /**
     * Drop comments, blank lines, session settings, ownership and psql meta-commands such as the
     * random-keyed `\restrict` lines that pg_dump 17.6+ writes.
     */
    public function normalize(string $dump): string
    {
        $lines = preg_split('/\R/', $dump) ?: [];

        $kept = array_filter($lines, fn (string $line): bool => ! $this->isNoise($line));

        return implode("\n", $kept)."\n";
    }

    private function isNoise(string $line): bool
    {
        $trimmed = trim($line);

        return $trimmed === ''
            || str_starts_with($trimmed, '--')
            || str_starts_with($trimmed, '\\')
            || str_starts_with($trimmed, 'SET ')
            || str_starts_with($trimmed, 'SELECT pg_catalog.set_config(')
            || preg_match('/^ALTER .+ OWNER TO /', $trimmed) === 1;
    }
}
