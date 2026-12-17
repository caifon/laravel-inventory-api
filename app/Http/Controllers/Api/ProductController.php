<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->with('category') // eager loading: evita N+1 na listagem
            ->when($request->filled('category_id'),
                fn ($q) => $q->byCategory($request->integer('category_id')))
            ->when($request->filled('search'),
                fn ($q) => $q->search($request->string('search')))
            ->when($request->boolean('low_stock'), fn ($q) => $q->lowStock())
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProductResource::collection($products);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated())->refresh();

        return (new ProductResource($product->load('category')))
            ->response()->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load('category'));
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product->load('category'));
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->stockMovements()->exists()) {
            throw ValidationException::withMessages([
                'product' => 'Produto com movimentações não pode ser excluído; desative-o (active=false).',
            ]);
        }

        $product->delete();

        return response()->json(null, 204);
    }

    /** Saldo atual + últimas movimentações do produto. */
    public function stock(Product $product): JsonResponse
    {
        $movements = $product->stockMovements()
            ->orderByDesc('occurred_at')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'current_stock' => $product->current_stock,
                'minimum_stock' => $product->minimum_stock,
                'below_minimum' => $product->current_stock < $product->minimum_stock,
                'last_movements' => StockMovementResource::collection($movements),
            ],
        ]);
    }
}
