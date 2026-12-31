<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Route;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $salesmen = Salesman::query()->with('user')->get();

        $customerGroups = CustomerGroup::query()->pluck('id', 'name');

        $routesByBranch = Route::query()->get()->groupBy('branch_id');

        $customerCounter = 1;

        $shopTemplates = [
            ['name' => 'Al Madina Cartoon World', 'shop_name' => 'Al Madina Cartoon World', 'customer_group_id' => $customerGroups['Cartoon Shops'], 'city' => 'Dubai', 'phone_prefix' => '+971 5'],
            ['name' => 'Window Dreams Decor', 'shop_name' => 'Window Dreams Decor LLC', 'customer_group_id' => $customerGroups['Home Decor'], 'city' => 'Dubai', 'phone_prefix' => '+971 5'],
            ['name' => 'Kids Fantasy Window Films', 'shop_name' => 'Kids Fantasy Window Films', 'customer_group_id' => $customerGroups['Kids Stores'], 'city' => 'Abu Dhabi', 'phone_prefix' => '+971 5'],
            ['name' => 'Sharjah Cartoon Gallery', 'shop_name' => 'Sharjah Cartoon Gallery', 'customer_group_id' => $customerGroups['Cartoon Shops'], 'city' => 'Sharjah', 'phone_prefix' => '+971 5'],
            ['name' => 'Muscat Kids Decor Centre', 'shop_name' => 'Muscat Kids Decor Centre', 'customer_group_id' => $customerGroups['Kids Stores'], 'city' => 'Muscat', 'phone_prefix' => '+968 9'],
            ['name' => 'Salalah Window Art Shop', 'shop_name' => 'Salalah Window Art', 'customer_group_id' => $customerGroups['Cartoon Shops'], 'city' => 'Salalah', 'phone_prefix' => '+968 9'],
            ['name' => 'Doha Cartoon Corner', 'shop_name' => 'Doha Cartoon Corner', 'customer_group_id' => $customerGroups['Cartoon Shops'], 'city' => 'Doha', 'phone_prefix' => '+974 3'],
            ['name' => 'Little Heroes Window Films', 'shop_name' => 'Little Heroes Window Films', 'customer_group_id' => $customerGroups['Kids Stores'], 'city' => 'Dubai', 'phone_prefix' => '+971 5'],
            ['name' => 'Emirates Home Sticker & Film', 'shop_name' => 'Emirates Home Sticker & Film', 'customer_group_id' => $customerGroups['Home Decor'], 'city' => 'Abu Dhabi', 'phone_prefix' => '+971 5'],
            ['name' => 'Gulf Cartoon Wholesale', 'shop_name' => 'Gulf Cartoon Wholesale LLC', 'customer_group_id' => $customerGroups['Wholesale'], 'city' => 'Sharjah', 'phone_prefix' => '+971 5'],
            ['name' => 'Ruwi Window Decoration Store', 'shop_name' => 'Ruwi Window Decoration Store', 'customer_group_id' => $customerGroups['Cartoon Shops'], 'city' => 'Muscat', 'phone_prefix' => '+968 9'],
            ['name' => 'Al Hail Kids Room Decor', 'shop_name' => 'Al Hail Kids Room Decor', 'customer_group_id' => $customerGroups['Home Decor'], 'city' => 'Muscat', 'phone_prefix' => '+968 9'],
        ];

        foreach ($salesmen as $salesman) {
            $customersPerSalesman = fake()->numberBetween(4, 6);

            $manager = User::query()
                ->where('country_id', $salesman->country_id)
                ->where('role', 'Manager')
                ->first();

            $branchRoutes = $routesByBranch->get($salesman->branch_id);

            for ($i = 0; $i < $customersPerSalesman; $i++) {
                $template = $shopTemplates[($customerCounter - 1) % count($shopTemplates)];

                Customer::query()->create([
                    'code' => 'CX' . str_pad((string) $customerCounter, 5, '0', STR_PAD_LEFT),
                    'country_id' => $salesman->country_id,
                    'branch_id' => $salesman->branch_id,
                    'salesman_id' => $salesman->id,
                    'name' => $template['name'],
                    'shop_name' => $template['shop_name'],
                    'contact_person' => fake()->name(),
                    'email' => fake()->optional(0.7)->safeEmail(),
                    'phone' => fake()->numerify($template['phone_prefix'] . '# ### ####'),
                    'address' => fake()->streetAddress() . ', ' . $template['city'],
                    'city' => $template['city'],
                    'state' => $template['city'],
                    'postal_code' => fake()->optional()->postcode(),
                    'latitude' => fake()->latitude(23.0, 26.0),
                    'longitude' => fake()->longitude(51.0, 56.0),
                    'customer_group_id' => $template['customer_group_id'],
                    'route_id' => $branchRoutes?->random()?->id,
                    'status' => fake()->randomElement(['active', 'active', 'active', 'inactive']),
                    'notes' => fake()->optional(0.3)->randomElement([
                        'Interested in Disney and children\'s cartoon catalog editions.',
                        'Requests quarterly replenishment of window cartoon catalogs.',
                        'Displays catalogs near window film sample boards.',
                        'Prefers superhero and action-themed catalog batches.',
                        'New cartoon shop — needs initial catalog set for display.',
                    ]),
                    'registered_by' => $manager?->id ?? $salesman->user_id,
                ]);

                $customerCounter++;
            }
        }
    }
}