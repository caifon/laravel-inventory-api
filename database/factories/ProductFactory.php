<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'sku' => 'SKU-'.fake()->unique()->numerify('######'),
            'name' => fake()->words(3, true),
            'price' => fake()->randomFloat(2, 5, 500),
            // Saldo nasce zerado: quem move o saldo é o StockService,
            // sempre junto de uma movimentação. Assim a conferência
            // saldo calculado vs coluna fecha nos testes.
            'current_stock' => 0,
            'minimum_stock' => fake()->numberBetween(5, 20),
            'active' => true,
        ];
    }

    public function withStock(int $quantity): static
    {
        return $this->state(fn () => ['current_stock' => $quantity]);
    }
}
