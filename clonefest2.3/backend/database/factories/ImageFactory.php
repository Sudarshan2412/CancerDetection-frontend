<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Image>
 */
class ImageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'filename' => $this->faker->unique()->lexify('img_??????.jpg'),
            'storage_path' => $this->faker->filePath(),
            'mime_type' => 'image/jpeg',
            'uploaded_by' => 1, // update in seeder for random user
            'privacy' => $this->faker->randomElement(['public','unlisted','private']),
            'title' => $this->faker->sentence(3),
            'caption' => $this->faker->sentence(),
            'alt_text' => $this->faker->words(3, true),
            'width' => $this->faker->numberBetween(400, 4000),
            'height' => $this->faker->numberBetween(400, 4000),
            'size_bytes' => $this->faker->numberBetween(10000, 5000000),
            'exif' => null,
            'license' => $this->faker->randomElement(['CC0','CC-BY','CC-BY-SA','Proprietary']),
            'attribution' => $this->faker->name(),
            'uploaded_at' => $this->faker->dateTimeThisYear(),
            'generation_meta' => null,
        ];
    }
}
