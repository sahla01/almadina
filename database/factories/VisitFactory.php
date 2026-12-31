<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Salesman;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('V[0-9]{5}'),
            'customer_id' => Customer::factory(),
            'salesman_id' => Salesman::factory(),
            'visit_date' => fake()->dateTimeBetween('-1 month', 'now'),
            'visit_type' => 'distribution',
            'notes' => fake()->optional()->sentence(),
            'latitude' => fake()->optional()->latitude(),
            'longitude' => fake()->optional()->longitude(),
        ];
    }
}
