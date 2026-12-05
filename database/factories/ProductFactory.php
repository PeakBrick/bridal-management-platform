<?php

namespace Database\Factories;

use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_category_id' => ProductCategory::factory(),
            'name' => fake()->words(3, true),
            'cleaning_amount' => fake()->randomFloat(2, 10, 100),
            'suggested_rent_amount' => fake()->randomFloat(2, 50, 1000),
            'status' => ProductStatus::Active,
            'current_location' => ProductLocation::InStore,
            'rent_count' => 0,
        ];
    }

    public function rentedOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'current_location' => ProductLocation::RentedOut,
        ]);
    }
}
