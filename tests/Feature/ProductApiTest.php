<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_product_with_zero_stock(): void
    {
        $category = Category::factory()->create();

        $this->postJson('/api/products', [
            'category_id' => $category->id,
            'sku' => 'PAP-001', 'name' => 'Caderno', 'price' => 24.90,
            'minimum_stock' => 10,
        ])->assertCreated()
            ->assertJsonPath('data.current_stock', 0)
            ->assertJsonPath('data.category.id', $category->id);

        $this->assertDatabaseHas('products', ['sku' => 'PAP-001']);
    }

    public function test_rejects_duplicate_sku(): void
    {
        Product::factory()->create(['sku' => 'PAP-001']);
        $category = Category::factory()->create();

        $this->postJson('/api/products', [
            'category_id' => $category->id,
            'sku' => 'PAP-001', 'name' => 'Outro', 'price' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('sku');
    }

    public function test_filters_by_category_and_search(): void
    {
        $a = Category::factory()->create();
        $b = Category::factory()->create();
        Product::factory()->create(['category_id' => $a->id, 'name' => 'Mouse USB']);
        Product::factory()->create(['category_id' => $b->id, 'name' => 'Caderno']);

        $this->getJson("/api/products?category_id={$a->id}")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Mouse USB');

        $this->getJson('/api/products?search=caderno')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_update_cannot_change_stock_directly(): void
    {
        $product = Product::factory()->create(['current_stock' => 7]);

        $this->patchJson("/api/products/{$product->id}", [
            'name' => 'Nome novo', 'current_stock' => 999,
        ])->assertOk()->assertJsonPath('data.current_stock', 7);
    }

    public function test_stock_endpoint_returns_balance_and_last_movements(): void
    {
        $product = Product::factory()->create(['minimum_stock' => 10]);
        $stock = app(StockService::class);
        $stock->register($product->id, StockMovementType::In, 50, 'Inicial');
        $stock->register($product->id, StockMovementType::Out, 45, 'Venda');

        $this->getJson("/api/products/{$product->id}/stock")
            ->assertOk()
            ->assertJsonPath('data.current_stock', 5)
            ->assertJsonPath('data.below_minimum', true)
            ->assertJsonCount(2, 'data.last_movements');
    }

    public function test_cannot_delete_product_with_movements(): void
    {
        $product = Product::factory()->create();
        app(StockService::class)
            ->register($product->id, StockMovementType::In, 10, 'Inicial');

        $this->deleteJson("/api/products/{$product->id}")->assertUnprocessable();
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }
}
