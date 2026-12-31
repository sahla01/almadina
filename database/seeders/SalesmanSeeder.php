<?php

namespace Database\Seeders;

use App\Models\Salesman;
use App\Models\User;
use Illuminate\Database\Seeder;

class SalesmanSeeder extends Seeder
{
    public function run(): void
    {
        $salesmenUsers = User::query()->where('role', 'SalesMen')->orderBy('id')->get();

        $targets = [
            ['employee_code' => 'EMP00001', 'target_customers' => 40, 'target_catalogs' => 150, 'target_visits' => 80],
            ['employee_code' => 'EMP00002', 'target_customers' => 35, 'target_catalogs' => 120, 'target_visits' => 70],
            ['employee_code' => 'EMP00003', 'target_customers' => 30, 'target_catalogs' => 100, 'target_visits' => 60],
            ['employee_code' => 'EMP00004', 'target_customers' => 45, 'target_catalogs' => 180, 'target_visits' => 90],
            ['employee_code' => 'EMP00005', 'target_customers' => 38, 'target_catalogs' => 140, 'target_visits' => 75],
            ['employee_code' => 'EMP00006', 'target_customers' => 42, 'target_catalogs' => 160, 'target_visits' => 85],
        ];

        foreach ($salesmenUsers as $index => $user) {
            Salesman::query()->create([
                'user_id' => $user->id,
                'employee_code' => $targets[$index]['employee_code'],
                'country_id' => $user->country_id,
                'branch_id' => $user->branch_id,
                'hire_date' => now()->subYears(fake()->numberBetween(1, 5))->subMonths(fake()->numberBetween(0, 11)),
                'target_customers' => $targets[$index]['target_customers'],
                'target_catalogs' => $targets[$index]['target_catalogs'],
                'target_visits' => $targets[$index]['target_visits'],
                'is_active' => true,
            ]);
        }
    }
}
