<?php

namespace Database\Factories;

use App\Enums\RateSource;
use App\Models\ExchangeRate;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExchangeRate>
 */
class ExchangeRateFactory extends Factory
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
            'from_currency' => 'USD',
            'to_currency' => 'EGP',
            'rate' => '48.5000000000',
            'effective_on' => now()->toDateString(),
        ];
    }

    public function usdToEgp(string $rate, string $date): static
    {
        return $this->state(fn (): array => [
            'from_currency' => 'USD',
            'to_currency' => 'EGP',
            'rate' => $rate,
            'effective_on' => $date,
        ]);
    }

    public function manual(): static
    {
        return $this->state(fn (): array => ['source' => RateSource::Manual]);
    }

    public function automatic(): static
    {
        return $this->state(fn (): array => ['source' => RateSource::Automatic, 'created_by' => null]);
    }
}
