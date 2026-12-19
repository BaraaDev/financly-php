<?php

use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Models\RecurringRule;
use App\Support\Finance\RecurrenceSchedule;
use Carbon\CarbonImmutable;

function rule(string $frequency, string $start, int $interval = 1, string $endMode = 'never', ?int $max = null, ?string $endsOn = null): RecurringRule
{
    return new RecurringRule([
        'frequency' => RecurrenceFrequency::from($frequency),
        'interval' => $interval,
        'starts_on' => $start,
        'end_mode' => RecurrenceEnd::from($endMode),
        'max_occurrences' => $max,
        'ends_on' => $endsOn,
    ]);
}

function dates(RecurringRule $rule, int $count): array
{
    return array_map(fn (int $n) => RecurrenceSchedule::dateFor($rule, $n)->toDateString(), range(0, $count - 1));
}

it('falls back to the last day of shorter months without drifting', function () {
    expect(dates(rule('monthly', '2026-01-31'), 5))->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31'])
        ->and(dates(rule('monthly', '2028-01-31'), 2))->toBe(['2028-01-31', '2028-02-29']);
});

it('repeats every N periods', function () {
    expect(dates(rule('monthly', '2026-10-28', 2), 3))->toBe(['2026-10-28', '2026-12-28', '2027-02-28'])
        ->and(dates(rule('weekly', '2026-10-01'), 3))->toBe(['2026-10-01', '2026-10-08', '2026-10-15'])
        ->and(dates(rule('daily', '2026-10-30', 3), 3))->toBe(['2026-10-30', '2026-11-02', '2026-11-05']);
});

it('keeps a yearly 29 February rule on the last day of February', function () {
    expect(dates(rule('yearly', '2024-02-29'), 5))->toBe(['2024-02-29', '2025-02-28', '2026-02-28', '2027-02-28', '2028-02-29']);
});

it('stops after N times or after the end date', function () {
    $count = rule('monthly', '2026-01-01', endMode: 'after_count', max: 12);
    $until = rule('monthly', '2026-01-15', endMode: 'on_date', endsOn: '2026-03-31');

    expect(RecurrenceSchedule::nextDueAfter($count, 11)?->toDateString())->toBe('2026-12-01')
        ->and(RecurrenceSchedule::nextDueAfter($count, 12))->toBeNull()
        ->and(RecurrenceSchedule::nextDueAfter($until, 2)?->toDateString())->toBe('2026-03-15')
        ->and(RecurrenceSchedule::nextDueAfter($until, 3))->toBeNull()
        ->and(RecurrenceSchedule::isPastEnd(rule('daily', '2026-01-01'), 1000, CarbonImmutable::parse('2030-01-01')))->toBeFalse();
});
