<?php

namespace Database\Factories;

use App\Models\HistoryLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HistoryLog>
 */
class HistoryLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'trackable_type' => Product::class,
            'trackable_id' => Product::factory(),
            'event' => fake()->randomElement(['created', 'updated', 'status_changed']),
            'notes' => fake()->optional()->sentence(),
            'changes' => null,
            'actual_date' => now(),
        ];
    }

    public function byBot(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
        ]);
    }
}
