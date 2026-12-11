<?php

namespace Database\Factories;

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeasurementField>
 */
class MeasurementFieldFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->word(),
            'key' => fake()->unique()->slug(2),
            'description' => fake()->optional()->sentence(),
            'section' => fake()->randomElement(MeasurementSection::cases()),
            'input_type' => MeasurementInputType::Number,
            'default_unit' => MeasurementUnit::Centimeter,
            'options' => null,
        ];
    }
}
