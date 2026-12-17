<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\StockMovement> */
class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'type' => StockMovementType::In,
            'quantity' => fake()->numberBetween(1, 50),
            'reason' => fake()->sentence(3),
            'occurred_at' => now(),
        ];
    }

    public function out(): static
    {
        return $this->state(fn () => ['type' => StockMovementType::Out]);
    }
}
