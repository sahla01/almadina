<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Country;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // $uae = Country::query()->where('code', 'ARE')->firstOrFail();
        // $oman = Country::query()->where('code', 'OMN')->firstOrFail();
        // $dubaiHq = Branch::query()->where('code', 'BR00001')->firstOrFail();
        // $abuDhabi = Branch::query()->where('code', 'BR00002')->firstOrFail();
        // $muscat = Branch::query()->where('code', 'BR00004')->firstOrFail();
        // $sharjah = Branch::query()->where('code', 'BR00003')->firstOrFail();
        // $roleIds = Role::query()->pluck('id', 'name');

        // User::query()->create([
        //     'name' => 'Ahmed Al Rashid',
        //     'email' => 'almadina.operations@gmail.com',
        //     'password' => Hash::make('Madina@47Store#26'),
        //     'role' => 'Super Admin',
        //     'role_id' => $roleIds['Super Admin'] ?? null,
        //     'country_id' => null,
        //     'branch_id' => null,
        //     'phone' => '+971 50 111 0001',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subHours(2),
        // ]);



        $roleIds = Role::query()->pluck('id', 'name');

        User::query()->updateOrCreate(
            [
                'id' => 1, // existing user ID
            ],
            [
                'name' => 'Al Madina',
                'email' => 'almadina.operations@gmail.com',
                'password' => Hash::make('Madina@47Store#26'),
                'role' => 'Super Admin',
                'role_id' => $roleIds['Super Admin'] ?? null,
                'country_id' => null,
                'branch_id' => null,
                'phone' => '+971 50 111 0001',
                'is_active' => true,
                'email_verified_at' => now(),
                'last_login_at' => now()->subHours(2),
            ]
        );

        // $dubaiAdmin = User::query()->create([
        //     'name' => 'Fatima Al Mazrouei',
        //     'email' => 'manager.dubai@almadinagroup.ae',
        //     'password' => Hash::make('password'),
        //     'role' => 'Admin',
        //     'role_id' => $roleIds['Admin'] ?? null,
        //     'country_id' => $uae->id,
        //     'branch_id' => $dubaiHq->id,
        //     'phone' => '+971 50 222 0002',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subDay(),
        // ]);
        // $dubaiAdmin->branches()->sync([$dubaiHq->id, $sharjah->id]);

        // $abuDhabiAdmin = User::query()->create([
        //     'name' => 'Khalid Al Nuaimi',
        //     'email' => 'manager.abudhabi@almadinagroup.ae',
        //     'password' => Hash::make('password'),
        //     'role' => 'Admin',
        //     'role_id' => $roleIds['Admin'] ?? null,
        //     'country_id' => $uae->id,
        //     'branch_id' => $abuDhabi->id,
        //     'phone' => '+971 50 333 0003',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subDays(2),
        // ]);
        // $abuDhabiAdmin->branches()->sync([$abuDhabi->id]);

        // $muscatManager = User::query()->create([
        //     'name' => 'Omar Al Balushi',
        //     'email' => 'manager.muscat@almadinagroup.om',
        //     'password' => Hash::make('password'),
        //     'role' => 'Manager',
        //     'role_id' => $roleIds['Manager'] ?? null,
        //     'country_id' => $oman->id,
        //     'branch_id' => $muscat->id,
        //     'phone' => '+968 99 444 004',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subHours(5),
        // ]);
        // $muscatManager->branches()->sync([$muscat->id]);

        // $director = User::query()->create([
        //     'name' => 'Tariq Al Mansoori',
        //     'email' => 'director@almadinagroup.ae',
        //     'password' => Hash::make('password'),
        //     'role' => 'Director',
        //     'role_id' => $roleIds['Director'] ?? null,
        //     'country_id' => $uae->id,
        //     'branch_id' => $dubaiHq->id,
        //     'phone' => '+971 50 444 0004',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subHours(4),
        // ]);
        // $director->branches()->sync([$dubaiHq->id, $abuDhabi->id, $sharjah->id, $muscat->id]);

        // $warehouseUser = User::query()->create([
        //     'name' => 'Hassan Al Zaabi',
        //     'email' => 'warehouse.dubai@almadinagroup.ae',
        //     'password' => Hash::make('password'),
        //     'role' => 'Warehouse',
        //     'role_id' => $roleIds['Warehouse'] ?? null,
        //     'country_id' => $uae->id,
        //     'branch_id' => $dubaiHq->id,
        //     'phone' => '+971 50 555 0005',
        //     'is_active' => true,
        //     'email_verified_at' => now(),
        //     'last_login_at' => now()->subHours(8),
        // ]);
        // $warehouseUser->branches()->sync([$dubaiHq->id, $abuDhabi->id]);

        // $salesmen = [
        //     ['name' => 'Mohammed Al Farsi', 'email' => 'mohammed.farsi@almadinagroup.ae', 'branch' => $dubaiHq, 'phone' => '+971 50 601 0001'],
        //     ['name' => 'Yusuf Al Ketbi', 'email' => 'yusuf.ketbi@almadinagroup.ae', 'branch' => $abuDhabi, 'phone' => '+971 50 602 0002'],
        //     ['name' => 'Rashid Al Shamsi', 'email' => 'rashid.shamsi@almadinagroup.ae', 'branch' => $sharjah, 'phone' => '+971 50 603 0003'],
        //     ['name' => 'Saeed Al Hinai', 'email' => 'saeed.hinai@almadinagroup.om', 'branch' => $muscat, 'phone' => '+968 99 604 004'],
        //     ['name' => 'Ali Al Jabri', 'email' => 'ali.jabri@almadinagroup.om', 'branch' => $muscat, 'phone' => '+968 99 605 005'],
        //     ['name' => 'Hamad Al Thani', 'email' => 'hamad.thani@almadinagroup.qa', 'branch' => Branch::query()->where('code', 'BR00006')->firstOrFail(), 'phone' => '+974 55 606 006'],
        // ];

        // foreach ($salesmen as $salesman) {
        //     $user = User::query()->create([
        //         'name' => $salesman['name'],
        //         'email' => $salesman['email'],
        //         'password' => Hash::make('password'),
        //         'role' => 'SalesMen',
        //         'role_id' => $roleIds['SalesMen'] ?? null,
        //         'country_id' => $salesman['branch']->country_id,
        //         'branch_id' => $salesman['branch']->id,
        //         'phone' => $salesman['phone'],
        //         'is_active' => true,
        //         'email_verified_at' => now(),
        //         'last_login_at' => fake()->dateTimeBetween('-7 days', 'now'),
        //     ]);
        //     $user->branches()->sync([$salesman['branch']->id]);
        // }
    }
}
