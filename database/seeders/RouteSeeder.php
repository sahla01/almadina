<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class RouteSeeder extends Seeder
{
    public function run(): void
    {
        $routesByBranchCode = [
            'BR00001' => [
                ['name' => 'Dubai North Route', 'description' => 'Deira, Al Qusais and Sheikh Zayed Road corridor shops.'],
                ['name' => 'Dubai South Route', 'description' => 'Business Bay, Al Barsha and Jebel Ali retail coverage.'],
            ],
            'BR00002' => [
                ['name' => 'Abu Dhabi Corniche Route', 'description' => 'Al Markaziyah, Corniche and downtown Abu Dhabi shops.'],
                ['name' => 'Abu Dhabi Mussafah Route', 'description' => 'Mussafah and industrial area retail coverage.'],
            ],
            'BR00003' => [
                ['name' => 'Sharjah Industrial Route', 'description' => 'Industrial Area 12 and surrounding wholesale outlets.'],
                ['name' => 'Sharjah City Route', 'description' => 'Al Nahda and central Sharjah retail shops.'],
            ],
            'BR00004' => [
                ['name' => 'Muscat Ruwi Route', 'description' => 'Ruwi High Street and CBD shop coverage.'],
                ['name' => 'Muscat Al Hail Route', 'description' => 'Al Hail and Ghubra retail coverage.'],
            ],
            'BR00005' => [
                ['name' => 'Salalah Dahariz Route', 'description' => 'Al Dahariz commercial district coverage.'],
            ],
            'BR00006' => [
                ['name' => 'Doha Sadd Route', 'description' => 'Al Sadd Street and Zone 38 shop coverage.'],
            ],
        ];

        foreach ($routesByBranchCode as $branchCode => $routes) {
            $branch = Branch::query()->where('code', $branchCode)->first();

            if (! $branch) {
                continue;
            }

            foreach ($routes as $route) {
                $branch->routes()->create([
                    'name' => $route['name'],
                    'description' => $route['description'],
                    'is_active' => true,
                ]);
            }
        }
    }
}
