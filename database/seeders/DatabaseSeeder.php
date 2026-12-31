<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            BranchSeeder::class,
            RouteSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
            SalesmanSeeder::class,
            CustomerGroupSeeder::class,
            CatalogSeeder::class,
            CustomerSeeder::class,
            CatalogAllocationSeeder::class,
            StockMovementSeeder::class,
            VisitSeeder::class,
            CatalogDispatchSeeder::class,
            UserActivityLogSeeder::class,
        ]);
    }
}
