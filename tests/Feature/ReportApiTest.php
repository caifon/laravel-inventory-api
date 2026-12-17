<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
    }

    public function test_low_stock_report_joins_category(): void
    {
        $category = Category::factory()->create(['name' => 'Limpeza']);
        $low = Product::factory()->create([
            'category_id' => $category->id, 'sku' => 'LIM-001',
            'current_stock' => 3, 'minimum_stock' => 10,
        ]);
        Product::factory()->create([
            'category_id' => $category->id,
            'current_stock' => 50, 'minimum_stock' => 10,
        ]);

        $this->getJson('/api/reports/low-stock')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'LIM-001')
            ->assertJsonPath('data.0.category_name', 'Limpeza');
    }

    public function test_movements_summary_aggregates_by_product_and_month(): void
    {
        $product = Product::factory()->create(['sku' => 'PAP-001']);
        $this->stock->register($product->id, StockMovementType::In, 100, null, '2026-11-05 10:00:00');
        $this->stock->register($product->id, StockMovementType::Out, 30, null, '2026-11-20 10:00:00');
        $this->stock->register($product->id, StockMovementType::In, 50, null, '2026-12-02 10:00:00');

        $response = $this->getJson('/api/reports/movements-summary')
            ->assertOk()->assertJsonCount(2, 'data');

        $nov = collect($response->json('data'))->firstWhere('month', '2026-11');
        $this->assertSame(100, (int) $nov['total_in']);
        $this->assertSame(30, (int) $nov['total_out']);
        $this->assertSame(2, (int) $nov['movements_count']);
    }

    public function test_movements_summary_having_filters_groups(): void
    {
        $busy = Product::factory()->create();
        $quiet = Product::factory()->create();
        $this->stock->register($busy->id, StockMovementType::In, 10);
        $this->stock->register($busy->id, StockMovementType::Out, 4);
        $this->stock->register($quiet->id, StockMovementType::In, 10);

        // HAVING movements_count >= 2: só o produto com 2 movimentações.
        $this->getJson('/api/reports/movements-summary?min_movements=2')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_id', $busy->id);
    }

    public function test_category_stock_value_includes_empty_category(): void
    {
        $withProducts = Category::factory()->create(['name' => 'Informática']);
        Category::factory()->create(['name' => 'Vazia']);
        Product::factory()->create([
            'category_id' => $withProducts->id,
            'price' => 100, 'current_stock' => 4,
        ]);
        Product::factory()->create([
            'category_id' => $withProducts->id,
            'price' => 50, 'current_stock' => 2,
        ]);

        $response = $this->getJson('/api/reports/category-stock-value')
            ->assertOk()->assertJsonCount(2, 'data');

        $top = $response->json('data.0');
        $this->assertSame('Informática', $top['category_name']);
        $this->assertEquals(500, (float) $top['stock_value']); // 100*4 + 50*2

        $empty = collect($response->json('data'))->firstWhere('category_name', 'Vazia');
        $this->assertEquals(0, (float) $empty['stock_value']);
    }

    public function test_balance_check_matches_calculated_stock(): void
    {
        $product = Product::factory()->create();
        $this->stock->register($product->id, StockMovementType::In, 80);
        $this->stock->register($product->id, StockMovementType::Out, 25);
        Product::factory()->create(); // sem movimentações: saldo 0

        $response = $this->getJson('/api/reports/balance-check')->assertOk();

        foreach ($response->json('data') as $row) {
            $this->assertSame(0, $row['difference'], "SKU {$row['sku']} divergiu");
        }
        $row = collect($response->json('data'))->firstWhere('product_id', $product->id);
        $this->assertSame(55, $row['calculated_stock']);
    }
}
