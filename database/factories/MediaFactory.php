<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => MediaType::Image,
            'disk' => 'public',
            'path' => 'media/'.fake()->uuid().'.jpg',
            'original_name' => fake()->word().'.jpg',
            'description' => fake()->optional()->sentence(),
            'mime_type' => 'image/jpeg',
            'size' => fake()->numberBetween(10_000, 5_000_000),
            'created_by' => User::factory(),
        ];
    }

    public function video(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MediaType::Video,
            'path' => 'media/'.fake()->uuid().'.mp4',
            'original_name' => fake()->word().'.mp4',
            'mime_type' => 'video/mp4',
        ]);
    }

    public function document(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MediaType::Document,
            'path' => 'media/'.fake()->uuid().'.pdf',
            'original_name' => fake()->word().'.pdf',
            'mime_type' => 'application/pdf',
        ]);
    }
}
