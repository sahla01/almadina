<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Area>
 */
class AreaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $country = Country::factory()->create();
        $branch = Branch::factory()->create(['country_id' => $country->id]);

        return [
            'country_id' => $country->id,
            'branch_id' => $branch->id,
            'name' => fake()->city(),
            'is_active' => true,
        ];
    }
}
