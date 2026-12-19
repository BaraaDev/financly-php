<?php

namespace Database\Factories;

use App\Models\Currency;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Currency>
 */
class CurrencyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = fake()->unique()->currencyCode();

        return [
            'code' => $code,
            'name_ar' => $code,
            'name_en' => $code,
            'minor_unit' => 2,
            'symbol_ar' => $code,
            'symbol_en' => $code,
        ];
    }
}
