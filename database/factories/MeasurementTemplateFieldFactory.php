<?php

namespace Database\Factories;

use App\Models\MeasurementField;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeasurementTemplateField>
 */
class MeasurementTemplateFieldFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'measurement_template_id' => MeasurementTemplate::factory(),
            'measurement_field_id' => MeasurementField::factory(),
            'label' => null,
            'is_required' => fake()->boolean(),
            'unit' => null,
            'position' => 0,
            'section' => fake()->optional()->randomElement(['Upper body', 'Lower body']),
        ];
    }
}
