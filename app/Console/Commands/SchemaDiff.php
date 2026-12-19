<?php

namespace App\Console\Commands;

use App\Support\Benchmark\DomainTables;
use App\Support\Benchmark\SchemaNormalizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;

#[Signature('financly:schema-diff {left : First PostgreSQL database} {right : Second PostgreSQL database}')]
#[Description('Compare the domain-table schema of two databases (spec 008: PHP vs Rust edition)')]
class SchemaDiff extends Command
{
    /**
     * Execute the console command. Read-only: it only runs pg_dump --schema-only.
     */
    public function handle(SchemaNormalizer $normalizer): int
    {
        $left = $this->schemaOf($this->argument('left'), $normalizer);
        $right = $this->schemaOf($this->argument('right'), $normalizer);

        $tableCount = count(DomainTables::NAMES);

        if ($left === $right) {
            $this->info("Domain tables identical ({$tableCount} tables).");

            return self::SUCCESS;
        }

        $this->error('Domain tables differ:');
        $this->line($this->unifiedDiff($left, $right));

        return self::FAILURE;
    }

    private function schemaOf(string $database, SchemaNormalizer $normalizer): string
    {
        $connection = config('database.connections.pgsql');

        $command = [
            'pg_dump', '--schema-only', '--no-owner', '--no-privileges',
            '--host', (string) $connection['host'],
            '--port', (string) $connection['port'],
            '--username', (string) $connection['username'],
        ];

        foreach (DomainTables::NAMES as $table) {
            array_push($command, '--table', "public.{$table}");
        }

        $command[] = $database;

        $result = Process::env(['PGPASSWORD' => (string) $connection['password']])->run($command);

        if ($result->failed()) {
            throw new RuntimeException("pg_dump failed for [{$database}]: ".trim($result->errorOutput()));
        }

        $schema = $normalizer->normalize($result->output());

        $tablesFound = substr_count($schema, 'CREATE TABLE ');

        if ($tablesFound !== count(DomainTables::NAMES)) {
            throw new RuntimeException("[{$database}] has {$tablesFound} of the ".count(DomainTables::NAMES).' domain tables.');
        }

        return $schema;
    }

    private function unifiedDiff(string $left, string $right): string
    {
        $leftFile = tempnam(sys_get_temp_dir(), 'schema-left-');
        $rightFile = tempnam(sys_get_temp_dir(), 'schema-right-');

        file_put_contents($leftFile, $left);
        file_put_contents($rightFile, $right);

        $diff = Process::run(['diff', '-u', $leftFile, $rightFile])->output();

        unlink($leftFile);
        unlink($rightFile);

        return $diff;
    }
}
