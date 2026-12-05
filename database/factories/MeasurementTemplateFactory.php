<?php

namespace Database\Factories;

use App\Models\MeasurementTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeasurementTemplate>
 */
class MeasurementTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'version' => 1,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
