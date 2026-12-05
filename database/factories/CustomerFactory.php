<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'type' => CustomerType::Individual,
            'about' => fake()->optional()->sentence(),
        ];
    }

    public function serviceProvider(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => fake()->company(),
            'type' => CustomerType::ServiceProvider,
        ]);
    }
}
