<?php

namespace Database\Factories;

use App\Models\Country;
use App\Models\Customer;
use App\Models\Phone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Phone>
 */
class PhoneFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phoneable_type' => Customer::class,
            'phoneable_id' => Customer::factory(),
            'country_id' => fn (): int => Country::query()->inRandomOrder()->value('id') ?? Country::factory()->create()->id,
            'phone' => fake()->phoneNumber(),
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_primary' => true,
        ]);
    }
}
