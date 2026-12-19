<?php

namespace Database\Factories;

use App\Enums\PeriodStatus;
use App\Models\FinancialPeriod;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialPeriod>
 */
class FinancialPeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->startOfMonth();

        return [
            'workspace_id' => Workspace::factory(),
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->endOfMonth()->toDateString(),
            'status' => PeriodStatus::Open,
        ];
    }

    public function month(string $yearMonth): static
    {
        $start = now()->parse($yearMonth.'-01');

        return $this->state(fn (): array => [
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->endOfMonth()->toDateString(),
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => PeriodStatus::Closed, 'closed_at' => now()]);
    }
}
