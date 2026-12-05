<?php

namespace Database\Factories;

use App\Enums\OrderItemType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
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
            'product_id' => Product::factory(),
            'type' => OrderItemType::Sale,
            'quantity' => 1,
            'is_new' => fake()->boolean(),
            'unit_price' => fake()->randomFloat(2, 50, 2000),
        ];
    }

    public function rental(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => OrderItemType::Rental,
        ]);
    }
}
