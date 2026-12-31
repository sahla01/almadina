<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Country;
use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserActivityLog>
 */
class UserActivityLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'log_name' => fake()->randomElement(['auth', 'catalog', 'visit', 'stock']),
            'event' => fake()->randomElement(['created', 'updated', 'deleted', 'viewed']),
            'description' => fake()->optional()->sentence(),
            'user_id' => User::factory(),
            'impersonator_id' => null,
            'subject_type' => null,
            'subject_id' => null,
            'properties' => null,
            'batch_uuid' => Str::uuid()->toString(),
            'country_id' => Country::factory(),
            'branch_id' => Branch::factory(),
            'source' => 'web',
            'device_type' => fake()->randomElement(['desktop', 'mobile', 'tablet']),
            'platform' => fake()->randomElement(['windows', 'macos', 'android', 'ios']),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'session_id' => Str::random(40),
            'url' => fake()->url(),
            'route_name' => fake()->optional()->slug(),
            'http_method' => fake()->randomElement(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']),
            'status' => 'success',
            'error_message' => null,
        ];
    }
}
