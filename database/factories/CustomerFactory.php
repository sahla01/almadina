<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $shopNames = [
            'Cartoon Window Gallery',
            'Kids Room Decor Hub',
            'Window Film & Cartoon Centre',
            'Little Stars Window Art',
            'Animated Home Decor',
            'Character Window Films',
        ];

        return [
            'code' => fake()->unique()->regexify('CX[0-9]{5}'),
            'country_id' => Country::factory(),
            'branch_id' => Branch::factory(),
            'salesman_id' => Salesman::factory(),
            'customer_type' => 'shop',
            'name' => fake()->randomElement($shopNames),
            'shop_name' => fake()->randomElement($shopNames),
            'contact_person' => fake()->optional()->name(),
            'email' => fake()->optional()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'address' => fake()->address(),
            'city' => fake()->city(),
            'state' => fake()->state(),
            'postal_code' => fake()->postcode(),
            'latitude' => fake()->optional()->latitude(),
            'longitude' => fake()->optional()->longitude(),
            'customer_group_id' => CustomerGroup::query()->inRandomOrder()->value('id') ?? CustomerGroup::factory(),
            'status' => 'active',
            'notes' => fake()->optional()->sentence(),
            'registered_by' => User::factory(),
        ];
    }
}
