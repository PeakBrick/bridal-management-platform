<?php

namespace Database\Factories;

use App\Enums\MeasurementUnit;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplateField;
use App\Models\MeasurementValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeasurementValue>
 */
class MeasurementValueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'measurement_set_id' => MeasurementSet::factory(),
            'measurement_template_field_id' => MeasurementTemplateField::factory(),
            'value' => (string) fake()->randomFloat(1, 20, 150),
            'unit' => MeasurementUnit::Centimeter,
            'notes' => null,
        ];
    }
}
