<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Country;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $uae = Country::query()->where('code', 'ARE')->firstOrFail();
        $oman = Country::query()->where('code', 'OMN')->firstOrFail();
        $qatar = Country::query()->where('code', 'QAT')->firstOrFail();

        $dubaiHq = Branch::query()->create([
            'country_id' => $uae->id,
            'parent_id' => null,
            'name' => 'Al Madina Group - Dubai HQ',
            'code' => 'BR00001',
            'address' => 'Sheikh Zayed Road, Business Bay',
            'city' => 'Dubai',
            'state' => 'Dubai',
            'phone' => '+971 4 123 4567',
            'email' => 'dubai.hq@almadinagroup.ae',
            'is_active' => true,
        ]);

        Branch::query()->create([
            'country_id' => $uae->id,
            'parent_id' => $dubaiHq->id,
            'name' => 'Al Madina Group - Abu Dhabi',
            'code' => 'BR00002',
            'address' => 'Khalifa Street, Al Markaziyah',
            'city' => 'Abu Dhabi',
            'state' => 'Abu Dhabi',
            'phone' => '+971 2 234 5678',
            'email' => 'abudhabi@almadinagroup.ae',
            'is_active' => true,
        ]);

        Branch::query()->create([
            'country_id' => $uae->id,
            'parent_id' => $dubaiHq->id,
            'name' => 'Al Madina Group - Sharjah',
            'code' => 'BR00003',
            'address' => 'Industrial Area 12',
            'city' => 'Sharjah',
            'state' => 'Sharjah',
            'phone' => '+971 6 345 6789',
            'email' => 'sharjah@almadinagroup.ae',
            'is_active' => true,
        ]);

        $muscatHq = Branch::query()->create([
            'country_id' => $oman->id,
            'parent_id' => null,
            'name' => 'Al Madina Group - Muscat',
            'code' => 'BR00004',
            'address' => 'Ruwi High Street, CBD',
            'city' => 'Muscat',
            'state' => 'Muscat',
            'phone' => '+968 24 567 890',
            'email' => 'muscat@almadinagroup.om',
            'is_active' => true,
        ]);

        Branch::query()->create([
            'country_id' => $oman->id,
            'parent_id' => $muscatHq->id,
            'name' => 'Al Madina Group - Salalah',
            'code' => 'BR00005',
            'address' => 'Al Dahariz Commercial District',
            'city' => 'Salalah',
            'state' => 'Dhofar',
            'phone' => '+968 23 456 789',
            'email' => 'salalah@almadinagroup.om',
            'is_active' => true,
        ]);

        Branch::query()->create([
            'country_id' => $qatar->id,
            'parent_id' => null,
            'name' => 'Al Madina Group - Doha',
            'code' => 'BR00006',
            'address' => 'Al Sadd Street, Zone 38',
            'city' => 'Doha',
            'state' => 'Doha',
            'phone' => '+974 44 567 890',
            'email' => 'doha@almadinagroup.qa',
            'is_active' => true,
        ]);
    }
}
