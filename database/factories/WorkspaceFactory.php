<?php

namespace Database\Factories;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => WorkspaceType::Business,
            'name' => fake()->company(),
            'base_currency' => 'EGP',
            'owner_id' => User::factory(),
        ];
    }

    /**
     * Every factory workspace is provisioned like a real one: owner membership, roles and chart of accounts.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Workspace $workspace): void {
            app(CreateWorkspace::class)->provision($workspace);
        });
    }

    public function personal(): static
    {
        return $this->state(fn (): array => ['type' => WorkspaceType::Personal, 'name' => 'مساحتي الشخصية']);
    }

    public function family(): static
    {
        return $this->state(fn (): array => ['type' => WorkspaceType::Family, 'name' => 'عائلة '.fake()->lastName()]);
    }

    public function business(): static
    {
        return $this->state(fn (): array => ['type' => WorkspaceType::Business]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    public function baseCurrency(string $code): static
    {
        return $this->state(fn (): array => ['base_currency' => $code]);
    }

    public function ownedBy(User $user): static
    {
        return $this->state(fn (): array => ['owner_id' => $user->id]);
    }
}
