<?php

namespace App\Http\Controllers\Api;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStockMovementRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $movements = StockMovement::query()
            ->with('product.category')
            ->when($request->filled('product_id'),
                fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('type'),
                fn ($q) => $q->ofType(StockMovementType::from($request->string('type'))))
            ->when($request->filled('from') && $request->filled('to'),
                fn ($q) => $q->betweenDates($request->string('from'), $request->string('to')))
            ->orderByDesc('occurred_at')
            ->paginate(min($request->integer('per_page', 15), 100));

        return StockMovementResource::collection($movements);
    }

    public function store(StoreStockMovementRequest $request): JsonResponse
    {
        $data = $request->validated();

        $movement = $this->stock->register(
            productId: $data['product_id'],
            type: StockMovementType::from($data['type']),
            quantity: $data['quantity'],
            reason: $data['reason'] ?? null,
            occurredAt: $data['occurred_at'] ?? null,
        );

        return (new StockMovementResource($movement))
            ->response()->setStatusCode(201);
    }
}
