<?php

namespace App\Console\Commands;

use App\Actions\Recurring\ProduceDueOccurrences;
use App\Support\Finance\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('financly:run-recurring {--date= : Run as if today were this date (not available in production)}')]
#[Description('Record or queue for confirmation every recurring transaction that is due (safe to run more than once a day)')]
class RunRecurringRules extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ProduceDueOccurrences $produceDueOccurrences): int
    {
        $date = $this->option('date');

        if ($date !== null && app()->isProduction()) {
            $this->error('The --date option is not available in production.');

            return self::FAILURE;
        }

        $today = $date !== null ? CarbonImmutable::parse($date) : Clock::today();
        $created = $produceDueOccurrences->handle($today);

        $this->info("Created {$created} recurring occurrences for {$today->toDateString()}.");

        return self::SUCCESS;
    }
}
