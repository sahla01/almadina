<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Visit;
use App\Models\VisitImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitImage>
 */
class VisitImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'invoice_id' => null,
            'uploaded_by' => User::factory(),
            'file_path' => fake()->filePath(),
            'file_type' => fake()->mimeType(),
            'image_type' => 'visit',
            'description' => fake()->optional()->sentence(),
        ];
    }
}
