<?php

namespace Database\Factories;

use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaAttachment>
 */
class MediaAttachmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_id' => Media::factory(),
            'attachable_type' => Product::MORPH_ALIAS,
            'attachable_id' => Product::factory(),
            'collection' => 'default',
            'sort_order' => 0,
        ];
    }
}
