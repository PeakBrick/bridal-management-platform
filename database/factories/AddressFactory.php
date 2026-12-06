<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\Country;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'addressable_type' => Customer::class,
            'addressable_id' => Customer::factory(),
            'address_line_1' => fake()->streetAddress(),
            'address_line_2' => fake()->optional()->buildingNumber(),
            'postal_code' => fake()->optional()->postcode(),
            'state' => fake()->optional()->city(),
            'country_id' => fn (): int => Country::query()->inRandomOrder()->value('id') ?? Country::factory()->create()->id,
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
