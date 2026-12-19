<?php

namespace Database\Factories;

use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Enums\RecurrenceMode;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\RecurringRule;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringRule>
 */
class RecurringRuleFactory extends Factory
{
    /**
     * Define the model's default state: a monthly 1,450.00 electricity bill, recorded automatically.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'template' => fn (array $attributes): array => [
                'kind' => 'expense',
                'amount' => '1450.00',
                'money_account' => MoneyAccount::factory()->bank()->create(['workspace_id' => $attributes['workspace_id']])->ulid,
                'category' => Category::query()->withoutGlobalScopes()->where('workspace_id', $attributes['workspace_id'])->where('system_key', 'housing')->value('ulid'),
                'party' => null,
                'description' => 'فاتورة الكهرباء',
                'note' => null,
            ],
            'frequency' => RecurrenceFrequency::Monthly,
            'interval' => 1,
            'starts_on' => '2026-10-28',
            'end_mode' => RecurrenceEnd::Never,
            'mode' => RecurrenceMode::Automatic,
            'occurrences_count' => 1,
            'next_due_on' => '2026-11-28',
        ];
    }

    public function forAccount(MoneyAccount $account, string $categoryKey = 'housing', string $amount = '1450.00', string $kind = 'expense'): static
    {
        return $this->state(fn (): array => [
            'workspace_id' => $account->workspace_id,
            'template' => [
                'kind' => $kind,
                'amount' => $amount,
                'money_account' => $account->ulid,
                'category' => Category::query()->withoutGlobalScopes()->where('workspace_id', $account->workspace_id)->where('system_key', $categoryKey)->value('ulid'),
                'party' => null,
                'description' => 'فاتورة الكهرباء',
                'note' => null,
            ],
        ]);
    }

    public function monthly(int $day = 28, string $startMonth = '2026-10'): static
    {
        $start = sprintf('%s-%02d', $startMonth, $day);

        return $this->state(fn (): array => [
            'frequency' => RecurrenceFrequency::Monthly,
            'starts_on' => $start,
            'occurrences_count' => 0,
            'next_due_on' => $start,
        ]);
    }

    public function weekly(string $start = '2026-10-01'): static
    {
        return $this->state(fn (): array => ['frequency' => RecurrenceFrequency::Weekly, 'starts_on' => $start, 'occurrences_count' => 0, 'next_due_on' => $start]);
    }

    public function daily(string $start = '2026-10-01'): static
    {
        return $this->state(fn (): array => ['frequency' => RecurrenceFrequency::Daily, 'starts_on' => $start, 'occurrences_count' => 0, 'next_due_on' => $start]);
    }

    public function yearly(string $start = '2024-02-29'): static
    {
        return $this->state(fn (): array => ['frequency' => RecurrenceFrequency::Yearly, 'starts_on' => $start, 'occurrences_count' => 0, 'next_due_on' => $start]);
    }

    public function automatic(): static
    {
        return $this->state(fn (): array => ['mode' => RecurrenceMode::Automatic]);
    }

    public function confirmFirst(): static
    {
        return $this->state(fn (): array => ['mode' => RecurrenceMode::Confirm]);
    }

    public function endingAfter(int $times): static
    {
        return $this->state(fn (): array => ['end_mode' => RecurrenceEnd::AfterCount, 'max_occurrences' => $times]);
    }

    public function endingOn(string $date): static
    {
        return $this->state(fn (): array => ['end_mode' => RecurrenceEnd::OnDate, 'ends_on' => $date]);
    }

    public function paused(string $reason = 'user'): static
    {
        return $this->state(fn (): array => ['paused_at' => now(), 'pause_reason' => $reason]);
    }
}
