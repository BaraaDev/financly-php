<?php

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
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
            'user_id' => User::factory(),
            'role' => 'read_only',
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Membership $membership): void {
            $membership->syncRoleAssignment();
        });
    }

    public function role(string $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    public function invited(?string $email = null): static
    {
        return $this->state(fn (): array => [
            'user_id' => null,
            'invited_email' => $email ?? fake()->unique()->safeEmail(),
            'status' => MembershipStatus::Invited,
            'invitation_token_hash' => hash('sha256', Str::random(40)),
            'invitation_expires_at' => now()->addDays(7),
            'joined_at' => null,
        ]);
    }

    public function expired(?string $email = null): static
    {
        return $this->invited($email)->state(fn (): array => ['invitation_expires_at' => now()->subDay()]);
    }

    public function removed(): static
    {
        return $this->state(fn (): array => ['status' => MembershipStatus::Removed, 'removed_at' => now()]);
    }

    public function inWorkspace(Workspace $workspace, ?User $user = null): static
    {
        return $this->state(fn (): array => array_filter([
            'workspace_id' => $workspace->id,
            'user_id' => $user?->id,
        ]));
    }
}
