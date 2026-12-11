<?php

namespace Database\Factories;

use App\Models\MeasurementTemplate;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductCategory>
 */
class ProductCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'measurement_template_id' => null,
        ];
    }

    public function withMeasurementTemplate(): static
    {
        return $this->state(fn (array $attributes) => [
            'measurement_template_id' => MeasurementTemplate::factory(),
        ]);
    }
}
