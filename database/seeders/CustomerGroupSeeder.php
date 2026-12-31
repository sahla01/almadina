<?php

namespace Database\Seeders;

use App\Models\CustomerGroup;
use Illuminate\Database\Seeder;

class CustomerGroupSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            [
                'name' => 'Cartoon Shops',
                'description' => 'Independent retail shops specializing in cartoon and character-themed window films and decor.',
                'is_active' => true,
            ],
            [
                'name' => 'Kids Stores',
                'description' => 'Retailers focused on children\'s room decor, kids-themed window films, and related accessories.',
                'is_active' => true,
            ],
            [
                'name' => 'Home Decor',
                'description' => 'Home decor and interior furnishing stores stocking window film and sticker catalogs.',
                'is_active' => true,
            ],
            [
                'name' => 'Wholesale',
                'description' => 'Bulk buyers and wholesale partners who redistribute catalogs to smaller retailers.',
                'is_active' => true,
            ],
         
        ];

        foreach ($groups as $group) {
            CustomerGroup::query()->create($group);
        }
    }
}