<?php

namespace Database\Factories;

use App\Models\MeasurementSet;
use App\Models\MeasurementTemplate;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeasurementSet>
 */
class MeasurementSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_item_id' => OrderItem::factory(),
            'measurement_template_id' => MeasurementTemplate::factory(),
            'measurement_template_version' => 1,
            'measured_for' => fake()->optional()->name(),
            'taken_at' => now(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
