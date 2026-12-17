<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Relatórios com query builder e SQL padrão portável entre
 * SQLite (testes/local) e MySQL (produção/Docker).
 */
class ReportService
{
    /** Produtos ativos abaixo do estoque mínimo, com a categoria. */
    public function lowStock(): Collection
    {
        return DB::table('products')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.active', true)
            ->whereColumn('products.current_stock', '<', 'products.minimum_stock')
            ->select([
                'products.id', 'products.sku', 'products.name',
                'products.current_stock', 'products.minimum_stock',
                'categories.name as category_name',
            ])
            ->orderBy('products.current_stock')
            ->get();
    }

    /**
     * Entradas e saídas agregadas por produto e mês.
     * SUM(CASE WHEN ...) separa os tipos numa passada só;
     * HAVING filtra depois da agregação (WHERE não enxerga o SUM).
     * substr(occurred_at, 1, 7) extrai 'AAAA-MM' nos dois bancos.
     */
    public function movementsSummary(int $minMovements = 1): Collection
    {
        return DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->select([
                'products.id as product_id',
                'products.sku',
                'products.name as product_name',
                DB::raw('substr(stock_movements.occurred_at, 1, 7) as month'),
                DB::raw("SUM(CASE WHEN stock_movements.type = 'entrada' THEN stock_movements.quantity ELSE 0 END) as total_in"),
                DB::raw("SUM(CASE WHEN stock_movements.type = 'saida' THEN stock_movements.quantity ELSE 0 END) as total_out"),
                DB::raw('COUNT(*) as movements_count'),
            ])
            ->groupBy('products.id', 'products.sku', 'products.name', 'month')
            ->having('movements_count', '>=', $minMovements)
            ->orderBy('month')
            ->orderBy('products.sku')
            ->get();
    }

    /** Valor total em estoque por categoria (LEFT JOIN: categoria vazia aparece zerada). */
    public function categoryStockValue(): Collection
    {
        return DB::table('categories')
            ->leftJoin('products', 'products.category_id', '=', 'categories.id')
            ->select([
                'categories.id as category_id',
                'categories.name as category_name',
                DB::raw('COUNT(products.id) as products_count'),
                DB::raw('COALESCE(SUM(products.current_stock), 0) as total_units'),
                DB::raw('COALESCE(SUM(products.price * products.current_stock), 0) as stock_value'),
            ])
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('stock_value')
            ->get();
    }

    /**
     * Conferência de saldo: recalcula o saldo somando as movimentações
     * (entrada +, saída -) e compara com a coluna current_stock.
     * difference diferente de zero indica divergência para investigar.
     */
    public function balanceCheck(): Collection
    {
        return DB::table('products')
            ->leftJoin('stock_movements', 'stock_movements.product_id', '=', 'products.id')
            ->select([
                'products.id as product_id',
                'products.sku',
                'products.current_stock',
                DB::raw("COALESCE(SUM(CASE WHEN stock_movements.type = 'entrada' THEN stock_movements.quantity WHEN stock_movements.type = 'saida' THEN -stock_movements.quantity ELSE 0 END), 0) as calculated_stock"),
            ])
            ->groupBy('products.id', 'products.sku', 'products.current_stock')
            ->orderBy('products.sku')
            ->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'sku' => $row->sku,
                'current_stock' => (int) $row->current_stock,
                'calculated_stock' => (int) $row->calculated_stock,
                'difference' => (int) $row->current_stock - (int) $row->calculated_stock,
            ]);
    }
}
