<?php

namespace Database\Factories;

use App\Enums\IdType;
use App\Models\Order;
use App\Models\RentalDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RentalDetail>
 */
class RentalDetailFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'id_type' => fake()->randomElement(IdType::cases()),
            'rental_start_date' => $startDate = fake()->dateTimeBetween('now', '+1 month'),
            'rental_end_date' => fake()->dateTimeBetween($startDate, (clone $startDate)->modify('+7 days')),
            'actual_return_date' => null,
            'security_deposit_amount' => fake()->randomFloat(2, 50, 500),
            'security_deposit_refunded_amount' => null,
            'security_deposit_refunded_at' => null,
        ];
    }

    public function returned(): static
    {
        return $this->state(fn (array $attributes) => [
            'actual_return_date' => $attributes['rental_end_date'],
            'security_deposit_refunded_amount' => $attributes['security_deposit_amount'],
            'security_deposit_refunded_at' => $attributes['rental_end_date'],
        ]);
    }
}
