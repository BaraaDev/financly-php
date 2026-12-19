<?php

namespace Database\Factories;

use App\Enums\OccurrenceStatus;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringOccurrence>
 */
class RecurringOccurrenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recurring_rule_id' => RecurringRule::factory()->confirmFirst(),
            'workspace_id' => fn (array $attributes): int => RecurringRule::query()->withoutGlobalScopes()->findOrFail($attributes['recurring_rule_id'])->workspace_id,
            'sequence' => 1,
            'due_on' => '2026-11-28',
            'status' => OccurrenceStatus::Waiting,
        ];
    }

    public function waiting(): static
    {
        return $this->state(fn (): array => ['status' => OccurrenceStatus::Waiting]);
    }

    public function skipped(): static
    {
        return $this->state(fn (): array => ['status' => OccurrenceStatus::Skipped, 'decided_at' => now()]);
    }
}
