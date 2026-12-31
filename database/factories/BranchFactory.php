<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'country_id' => Country::factory(),
            'parent_id' => null,
            'name' => fake()->company(),
            'code' => fake()->unique()->bothify('BR-####'),
            'address' => fake()->address(),
            'city' => fake()->city(),
            'state' => fake()->state(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->companyEmail(),
            'is_active' => true,
        ];
    }
}
