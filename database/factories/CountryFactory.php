<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->country(),
            'code' => fake()->unique()->countryCode(),
            'currency' => fake()->currencyCode(),
            'phone_code' => fake()->numerify('+###'),
            'settings' => null,
            'is_active' => true,
        ];
    }
}
