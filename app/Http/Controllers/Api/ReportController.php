<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function lowStock(): JsonResponse
    {
        return response()->json(['data' => $this->reports->lowStock()]);
    }

    public function movementsSummary(Request $request): JsonResponse
    {
        $min = max($request->integer('min_movements', 1), 1);

        return response()->json(['data' => $this->reports->movementsSummary($min)]);
    }

    public function categoryStockValue(): JsonResponse
    {
        return response()->json(['data' => $this->reports->categoryStockValue()]);
    }

    public function balanceCheck(): JsonResponse
    {
        return response()->json(['data' => $this->reports->balanceCheck()]);
    }
}
