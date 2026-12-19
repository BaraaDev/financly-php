<?php

namespace App\Console\Commands;

use App\Actions\Currencies\SyncExchangeRates as SyncExchangeRatesAction;
use App\Models\ExchangeRateFetch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('financly:sync-exchange-rates')]
#[Description('Fetch the latest exchange rates and save today\'s automatic rates for every workspace')]
class SyncExchangeRates extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SyncExchangeRatesAction $syncExchangeRates): int
    {
        $fetch = $syncExchangeRates->handle();

        if ($fetch->status === ExchangeRateFetch::FAILED) {
            $this->error("Exchange rate fetch failed: {$fetch->error}");

            return self::FAILURE;
        }

        $this->info("Saved {$fetch->rates_saved} rates (source updated {$fetch->source_updated_at?->format('Y-m-d H:i')}).");

        return self::SUCCESS;
    }
}
