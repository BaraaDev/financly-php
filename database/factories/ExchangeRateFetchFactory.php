<?php

namespace Database\Factories;

use App\Models\ExchangeRateFetch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExchangeRateFetch>
 */
class ExchangeRateFetchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => ExchangeRateFetch::SUCCEEDED,
            'source_updated_at' => now(),
            'rates_saved' => 1,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => ['status' => ExchangeRateFetch::SUCCEEDED, 'error' => null]);
    }

    public function failed(string $reason = 'Source unreachable'): static
    {
        return $this->state(fn (): array => ['status' => ExchangeRateFetch::FAILED, 'error' => $reason, 'rates_saved' => 0, 'source_updated_at' => null]);
    }
}
