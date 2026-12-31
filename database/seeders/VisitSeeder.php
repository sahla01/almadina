<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Visit;
use Illuminate\Database\Seeder;

class VisitSeeder extends Seeder
{
    public function run(): void
    {
        $customers = Customer::query()->with('salesman')->get();

        $newCustomerNotes = [
            'First visit — introduced the Al Madina catalog range.',
            'Explained the catalog distribution process to the new shop owner.',
            'Collected shop details and confirmed the delivery address.',
        ];

        $distributionNotes = [
            'Delivered new catalog batch and set up the window display.',
            'Dropped off catalog samples for customer review.',
            'Replenished catalog stock at the customer counter.',
        ];

        $followUpNotes = [
            'Checked catalog display and restocked window film samples.',
            'Customer requested more catalog options for the next visit.',
            'Discussed the upcoming order for the next batch.',
            'Store shelves need repositioning for better catalog visibility.',
        ];

        $visitCounter = 1;

        foreach ($customers as $customer) {
            if (! $customer->salesman) {
                continue;
            }

            $visitsForCustomer = fake()->numberBetween(3, 6);
            $daysAgo = fake()->numberBetween(50, 60);

            for ($i = 0; $i < $visitsForCustomer; $i++) {
                $visitType = $i === 0
                    ? 'new_customer'
                    : fake()->randomElement(['distribution', 'distribution', 'follow_up']);

                $notes = match ($visitType) {
                    'new_customer' => fake()->randomElement($newCustomerNotes),
                    'distribution' => fake()->randomElement($distributionNotes),
                    default => fake()->randomElement($followUpNotes),
                };

                Visit::query()->create([
                    'code' => 'V'.str_pad((string) $visitCounter, 5, '0', STR_PAD_LEFT),
                    'customer_id' => $customer->id,
                    'salesman_id' => $customer->salesman_id,
                    'visit_date' => now()->subDays($daysAgo),
                    'visit_type' => $visitType,
                    'notes' => fake()->boolean(70) ? $notes : null,
                    'latitude' => $customer->latitude ?? fake()->latitude(23.0, 26.0),
                    'longitude' => $customer->longitude ?? fake()->longitude(51.0, 56.0),
                ]);

                $visitCounter++;
                $daysAgo = max(1, $daysAgo - fake()->numberBetween(6, 14));
            }
        }
    }
}
