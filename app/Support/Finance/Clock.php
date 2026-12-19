<?php

namespace App\Support\Finance;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * "Today" as a financial date, in the configured timezone (config/financly.php).
 */
class Clock
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('financly.timezone'))->startOfDay();
    }

    /**
     * Whole calendar days from one date to another, ignoring times and timezones; negative when "to" is earlier.
     */
    public static function daysBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) CarbonImmutable::parse($from->toDateString())->diffInDays(CarbonImmutable::parse($to->toDateString()), false);
    }
}
