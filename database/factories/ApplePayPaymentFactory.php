<?php

namespace Database\Factories;

use App\Models\ApplePayPayment;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApplePayPayment>
 */
class ApplePayPaymentFactory extends Factory
{
    /**
     * Define the model's default state: a payment in the account's currency, waiting for its account.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'number' => '45.00',
            'currency' => null,
            'merchant' => fake()->company(),
            'card' => null,
            'paid_on' => '2026-10-30',
        ];
    }

    /**
     * Paid in a currency the phone named, such as "$10.00".
     */
    public function in(string $currency, string $number): static
    {
        return $this->state(fn (): array => ['currency' => $currency, 'number' => $number]);
    }
}
