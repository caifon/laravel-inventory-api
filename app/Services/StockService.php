<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Registra uma movimentação e atualiza o saldo na mesma transação.
     *
     * O produto é relido com lockForUpdate (SELECT ... FOR UPDATE no
     * MySQL) para duas saídas simultâneas não furarem o saldo. Se a
     * saída for maior que o saldo, lança ValidationException (422) e
     * a transação faz rollback: nem movimentação nem saldo são gravados.
     */
    public function register(
        int $productId,
        StockMovementType $type,
        int $quantity,
        ?string $reason = null,
        ?string $occurredAt = null,
    ): StockMovement {
        return DB::transaction(function () use ($productId, $type, $quantity, $reason, $occurredAt) {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);

            $newStock = $product->current_stock + ($type->sign() * $quantity);

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Estoque insuficiente: saldo atual {$product->current_stock}, saída solicitada {$quantity}.",
                ]);
            }

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => $quantity,
                'reason' => $reason,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            $product->update(['current_stock' => $newStock]);

            return $movement->load('product.category');
        });
    }
}
