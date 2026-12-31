<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    public function run(): void
    {
        $countries = [
            [
                'name' => 'United Arab Emirates',
                'code' => 'ARE',
                'currency' => 'AED',
                'phone_code' => '+971',
                'settings' => ['timezone' => 'Asia/Dubai', 'locale' => 'ar_AE'],
                'is_active' => true,
            ],
            [
                'name' => 'Sultanate of Oman',
                'code' => 'OMN',
                'currency' => 'OMR',
                'phone_code' => '+968',
                'settings' => ['timezone' => 'Asia/Muscat', 'locale' => 'ar_OM'],
                'is_active' => true,
            ],
            [
                'name' => 'State of Qatar',
                'code' => 'QAT',
                'currency' => 'QAR',
                'phone_code' => '+974',
                'settings' => ['timezone' => 'Asia/Qatar', 'locale' => 'ar_QA'],
                'is_active' => true,
            ],
            [
                'name' => 'Kingdom of Bahrain',
                'code' => 'BHR',
                'currency' => 'BHD',
                'phone_code' => '+973',
                'settings' => ['timezone' => 'Asia/Bahrain', 'locale' => 'ar_BH'],
                'is_active' => true,
            ],
            [
                'name' => 'Kingdom of Saudi Arabia',
                'code' => 'SAU',
                'currency' => 'SAR',
                'phone_code' => '+966',
                'settings' => ['timezone' => 'Asia/Riyadh', 'locale' => 'ar_SA'],
                'is_active' => true,
            ],
        ];

        foreach ($countries as $country) {
            Country::query()->create($country);
        }
    }
}
