<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Country;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Salesman>
 */
class SalesmanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_code' => fake()->unique()->bothify('EMP-####'),
            'country_id' => Country::factory(),
            'branch_id' => Branch::factory(),
            'hire_date' => fake()->optional()->date(),
            'target_customers' => fake()->numberBetween(10, 50),
            'target_catalogs' => fake()->numberBetween(50, 200),
            'target_visits' => fake()->numberBetween(20, 100),
            'is_active' => true,
        ];
    }
}
