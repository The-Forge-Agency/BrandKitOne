<?php

namespace Database\Factories;

use App\Models\Generation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->company();

        return [
            'brand_name' => $name,
            'original_filename' => 'logo.png',
            'original_mime' => 'image/png',
            'source_format' => 'png',
            'palette' => [
                'primary' => '#4338ca',
                'secondary' => '#312e81',
                'accent' => '#818cf8',
                'background' => '#eef2ff',
                'text' => '#1e1b4b',
            ],
            'zip_filename' => 'brandkit-'.Str::slug($name).'.zip',
            'zip_size' => $this->faker->numberBetween(300_000, 1_000_000),
        ];
    }
}
