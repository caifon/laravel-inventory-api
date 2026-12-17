<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(StockService $stock): void
    {
        $catalog = [
            'Papelaria' => [
                ['PAP-001', 'Caderno pautado 200 folhas', 24.90, 10],
                ['PAP-002', 'Caneta esferográfica azul (cx 50)', 39.90, 5],
                ['PAP-003', 'Papel sulfite A4 500 folhas', 32.50, 20],
            ],
            'Informática' => [
                ['INF-001', 'Mouse óptico USB', 59.90, 8],
                ['INF-002', 'Teclado ABNT2 USB', 89.90, 8],
                ['INF-003', 'Cabo HDMI 1,5m', 29.90, 15],
            ],
            'Limpeza' => [
                ['LIM-001', 'Detergente neutro 500ml', 3.49, 50],
                ['LIM-002', 'Álcool 70% 1L', 9.90, 30],
            ],
            'Embalagens' => [
                ['EMB-001', 'Caixa de papelão 30x30x30', 4.20, 100],
                ['EMB-002', 'Fita adesiva transparente 45mm', 7.90, 40],
            ],
        ];

        foreach ($catalog as $categoryName => $items) {
            $category = Category::create([
                'name' => $categoryName,
                'slug' => Str::slug($categoryName),
            ]);

            foreach ($items as [$sku, $name, $price, $minimum]) {
                $product = Product::create([
                    'category_id' => $category->id,
                    'sku' => $sku,
                    'name' => $name,
                    'price' => $price,
                    'minimum_stock' => $minimum,
                ]);

                // Movimentações passam pelo serviço: saldo e histórico
                // nascem consistentes, como em produção.
                $stock->register($product->id, StockMovementType::In, 120, 'Estoque inicial');
                $stock->register($product->id, StockMovementType::Out, 35, 'Venda balcão');
                $stock->register($product->id, StockMovementType::In, 50, 'Reposição fornecedor');
            }
        }

        // Um produto propositalmente abaixo do mínimo para o relatório.
        $low = Product::where('sku', 'LIM-001')->first();
        $stock->register($low->id, StockMovementType::Out, 100, 'Venda atacado');
    }
}
