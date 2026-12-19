<?php

namespace App\Support\Finance;

use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * Due dates of a recurring rule, always counted from its first date so month ends never drift (FR-022, US7-AS3).
 */
class RecurrenceSchedule
{
    /**
     * The date of the n-th occurrence; occurrence 0 is the first transaction itself.
     */
    public static function dateFor(RecurringRule $rule, int $sequence): CarbonImmutable
    {
        $start = CarbonImmutable::parse($rule->starts_on->toDateString());
        $steps = $sequence * $rule->interval;

        return match ($rule->frequency) {
            RecurrenceFrequency::Daily => $start->addDays($steps),
            RecurrenceFrequency::Weekly => $start->addWeeks($steps),
            RecurrenceFrequency::Monthly => $start->addMonthsNoOverflow($steps),
            RecurrenceFrequency::Yearly => $start->addYearsNoOverflow($steps),
        };
    }

    /**
     * Whether the occurrence with this sequence and date falls after the rule's end.
     */
    public static function isPastEnd(RecurringRule $rule, int $sequence, CarbonImmutable $date): bool
    {
        return match ($rule->end_mode) {
            RecurrenceEnd::Never => false,
            RecurrenceEnd::AfterCount => $sequence >= (int) $rule->max_occurrences,
            RecurrenceEnd::OnDate => $date->toDateString() > $rule->ends_on->toDateString(),
        };
    }

    /**
     * The next due date after the given number of produced occurrences, or null when the rule is finished.
     */
    public static function nextDueAfter(RecurringRule $rule, int $produced): ?CarbonImmutable
    {
        $next = self::dateFor($rule, $produced);

        return self::isPastEnd($rule, $produced, $next) ? null : $next;
    }
}
