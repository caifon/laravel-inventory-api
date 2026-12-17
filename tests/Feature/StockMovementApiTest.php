<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_increases_stock(): void
    {
        $product = Product::factory()->create();

        $this->postJson('/api/stock-movements', [
            'product_id' => $product->id, 'type' => 'entrada',
            'quantity' => 100, 'reason' => 'Compra fornecedor',
        ])->assertCreated()
            ->assertJsonPath('data.product.current_stock', 100);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'entrada', 'quantity' => 100,
        ]);
        $this->assertSame(100, $product->fresh()->current_stock);
    }

    public function test_exit_decreases_stock(): void
    {
        $product = Product::factory()->create(['current_stock' => 40]);

        $this->postJson('/api/stock-movements', [
            'product_id' => $product->id, 'type' => 'saida', 'quantity' => 15,
        ])->assertCreated();

        $this->assertSame(25, $product->fresh()->current_stock);
    }

    public function test_exit_above_balance_returns_422_and_writes_nothing(): void
    {
        $product = Product::factory()->create(['current_stock' => 10]);

        $this->postJson('/api/stock-movements', [
            'product_id' => $product->id, 'type' => 'saida', 'quantity' => 11,
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        // Rollback: nem movimentação, nem saldo alterado.
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(10, $product->fresh()->current_stock);
    }

    public function test_exit_equal_to_balance_is_allowed(): void
    {
        $product = Product::factory()->create(['current_stock' => 10]);

        $this->postJson('/api/stock-movements', [
            'product_id' => $product->id, 'type' => 'saida', 'quantity' => 10,
        ])->assertCreated();

        $this->assertSame(0, $product->fresh()->current_stock);
    }

    public function test_rejects_invalid_type_and_quantity(): void
    {
        $product = Product::factory()->create();

        $this->postJson('/api/stock-movements', [
            'product_id' => $product->id, 'type' => 'transferencia', 'quantity' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'quantity']);
    }

    public function test_lists_movements_filtered_by_type(): void
    {
        $product = Product::factory()->create();
        foreach ([['entrada', 50], ['saida', 20], ['entrada', 10]] as [$type, $qty]) {
            $this->postJson('/api/stock-movements', [
                'product_id' => $product->id, 'type' => $type, 'quantity' => $qty,
            ])->assertCreated();
        }

        $this->getJson('/api/stock-movements?type=saida')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quantity', 20);
    }
}
