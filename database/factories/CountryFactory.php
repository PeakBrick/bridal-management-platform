<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    /**
     * Real countries are seeded by the countries migration, so generated
     * names are fictional to avoid clashing with the unique name column.
     *
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' Republic',
            'dial_code' => '+'.fake()->numberBetween(1, 999),
        ];
    }
}
