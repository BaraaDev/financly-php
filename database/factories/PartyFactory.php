<?php

namespace Database\Factories;

use App\Enums\PartyKind;
use App\Models\Party;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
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
            'kind' => PartyKind::Person,
            'name' => fake()->name(),
            'roles' => ['contact'],
        ];
    }

    public function organization(): static
    {
        return $this->state(fn (): array => ['kind' => PartyKind::Organization, 'name' => fake()->company()]);
    }

    public function customer(): static
    {
        return $this->state(fn (): array => ['roles' => ['customer']]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
