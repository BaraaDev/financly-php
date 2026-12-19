<?php

namespace Database\Factories;

use App\Enums\FollowUpChannel;
use App\Models\Debt;
use App\Models\DebtFollowUp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DebtFollowUp>
 */
class DebtFollowUpFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'debt_id' => Debt::factory(),
            'workspace_id' => fn (array $attributes): int => Debt::query()->withoutGlobalScopes()->findOrFail($attributes['debt_id'])->workspace_id,
            'channel' => FollowUpChannel::Message,
            'note' => fake()->sentence(),
        ];
    }

    public function call(): static
    {
        return $this->state(fn (): array => ['channel' => FollowUpChannel::Call]);
    }

    public function dueOn(string $date): static
    {
        return $this->state(fn (): array => ['next_follow_up_on' => $date]);
    }
}
