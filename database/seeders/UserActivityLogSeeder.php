<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Visit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class UserActivityLogSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::query()->where('is_active', true)->get();

        $activityTemplates = [
            ['log_name' => 'auth', 'event' => 'login', 'description' => 'User logged in successfully', 'route_name' => 'login', 'http_method' => 'POST'],
            ['log_name' => 'auth', 'event' => 'logout', 'description' => 'User logged out', 'route_name' => 'logout', 'http_method' => 'POST'],
            ['log_name' => 'customer', 'event' => 'created', 'description' => 'New customer registered', 'route_name' => 'customers.store', 'http_method' => 'POST'],
            ['log_name' => 'customer', 'event' => 'updated', 'description' => 'Customer details updated', 'route_name' => 'customers.update', 'http_method' => 'PUT'],
            ['log_name' => 'visit', 'event' => 'created', 'description' => 'New visit recorded', 'route_name' => 'visits.store', 'http_method' => 'POST'],
            ['log_name' => 'visit', 'event' => 'viewed', 'description' => 'Visit details viewed', 'route_name' => 'visits.show', 'http_method' => 'GET'],
            ['log_name' => 'catalog', 'event' => 'allocated', 'description' => 'Catalog allocated to salesman', 'route_name' => 'catalog-allocations.store', 'http_method' => 'POST'],
            ['log_name' => 'stock', 'event' => 'transferred', 'description' => 'Stock transferred between branches', 'route_name' => 'stock-movements.store', 'http_method' => 'POST'],
            ['log_name' => 'catalog', 'event' => 'dispatched', 'description' => 'Catalog dispatched during visit', 'route_name' => 'catalog-dispatches.store', 'http_method' => 'POST'],
        ];

        foreach ($users as $user) {
            $logCount = fake()->numberBetween(3, 6);

            for ($i = 0; $i < $logCount; $i++) {
                $template = fake()->randomElement($activityTemplates);
                $subject = null;

                if ($template['log_name'] === 'customer') {
                    $subject = Customer::query()
                        ->where('country_id', $user->country_id)
                        ->inRandomOrder()
                        ->first();
                } elseif ($template['log_name'] === 'visit') {
                    $subject = Visit::query()
                        ->whereHas('salesman', fn ($q) => $q->where('country_id', $user->country_id))
                        ->inRandomOrder()
                        ->first();
                }

                UserActivityLog::query()->create([
                    'log_name' => $template['log_name'],
                    'event' => $template['event'],
                    'description' => $template['description'],
                    'user_id' => $user->id,
                    'impersonator_id' => null,
                    'subject_type' => $subject ? $subject::class : null,
                    'subject_id' => $subject?->id,
                    'properties' => $subject ? ['id' => $subject->id] : null,
                    'batch_uuid' => Str::uuid()->toString(),
                    'country_id' => $user->country_id,
                    'branch_id' => $user->branch_id,
                    'source' => fake()->randomElement(['web', 'web', 'mobile']),
                    'device_type' => fake()->randomElement(['desktop', 'mobile', 'tablet']),
                    'platform' => fake()->randomElement(['windows', 'macos', 'android', 'ios']),
                    'ip_address' => fake()->ipv4(),
                    'user_agent' => fake()->userAgent(),
                    'session_id' => Str::random(40),
                    'url' => fake()->url(),
                    'route_name' => $template['route_name'],
                    'http_method' => $template['http_method'],
                    'status' => 'success',
                    'error_message' => null,
                    'created_at' => fake()->dateTimeBetween('-30 days', 'now'),
                ]);
            }
        }
    }
}
