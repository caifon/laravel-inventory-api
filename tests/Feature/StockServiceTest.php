<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Testes de integração do serviço contra o banco (SQLite em memória):
 * a regra de estoque vive na transação, não no controller.
 */
class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_updates_balance_and_history_together(): void
    {
        $product = Product::factory()->create();
        $service = app(StockService::class);

        $service->register($product->id, StockMovementType::In, 30, 'Compra');
        $service->register($product->id, StockMovementType::Out, 12, 'Venda');

        $this->assertSame(18, $product->fresh()->current_stock);
        $this->assertSame(2, StockMovement::count());
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        $product = Product::factory()->create(['current_stock' => 5]);

        try {
            app(StockService::class)
                ->register($product->id, StockMovementType::Out, 6, 'Venda');
            $this->fail('Deveria ter lançado ValidationException');
        } catch (ValidationException) {
            $this->assertSame(0, StockMovement::count());
            $this->assertSame(5, $product->fresh()->current_stock);
        }
    }

    public function test_unknown_product_writes_nothing(): void
    {
        $this->expectException(ModelNotFoundException::class);

        try {
            app(StockService::class)
                ->register(999999, StockMovementType::In, 10);
        } finally {
            $this->assertSame(0, StockMovement::count());
        }
    }
}
