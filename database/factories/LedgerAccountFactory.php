<?php

namespace Database\Factories;

use App\Enums\LedgerAccountType;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LedgerAccount>
 */
class LedgerAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'code' => (string) fake()->unique()->numberBetween(7000, 9999),
            'name_ar' => 'حساب '.fake()->word(),
            'name_en' => ucfirst(fake()->word()).' account',
            'type' => LedgerAccountType::Asset,
            'is_postable' => true,
        ];
    }

    public function asset(): static
    {
        return $this->state(fn (): array => ['type' => LedgerAccountType::Asset]);
    }

    public function expense(): static
    {
        return $this->state(fn (): array => ['type' => LedgerAccountType::Expense]);
    }

    public function group(): static
    {
        return $this->state(fn (): array => ['is_postable' => false]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    public function currency(string $code): static
    {
        return $this->state(fn (): array => ['currency' => $code]);
    }
}
