<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\StockMovementController;
use Illuminate\Support\Facades\Route;

Route::apiResource('categories', CategoryController::class);
Route::apiResource('products', ProductController::class);
Route::get('products/{product}/stock', [ProductController::class, 'stock']);

Route::get('stock-movements', [StockMovementController::class, 'index']);
Route::post('stock-movements', [StockMovementController::class, 'store']);

Route::prefix('reports')->group(function () {
    Route::get('low-stock', [ReportController::class, 'lowStock']);
    Route::get('movements-summary', [ReportController::class, 'movementsSummary']);
    Route::get('category-stock-value', [ReportController::class, 'categoryStockValue']);
    Route::get('balance-check', [ReportController::class, 'balanceCheck']);
});
