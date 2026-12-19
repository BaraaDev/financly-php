<?php

namespace Database\Factories;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'locale' => 'ar',
            'appearance' => 'system',
            'accountant_mode' => false,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function english(): static
    {
        return $this->state(fn (): array => ['locale' => 'en']);
    }

    public function withTwoFactor(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Give the user the personal workspace that registration creates.
     */
    public function withPersonalWorkspace(): static
    {
        return $this->afterCreating(function (User $user): void {
            $workspace = app(CreateWorkspace::class)->handle($user, WorkspaceType::Personal, 'مساحتي الشخصية', 'EGP');
            $user->forceFill(['default_workspace_id' => $workspace->id])->save();
        });
    }
}
