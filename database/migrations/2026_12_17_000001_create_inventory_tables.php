<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('sku')->unique();
            $table->string('name');
            $table->decimal('price', 12, 2)->default(0);
            // Saldo mantido transacionalmente pelo StockService (lockForUpdate).
            // O relatório de conferência recalcula o saldo a partir das
            // movimentações e compara com esta coluna.
            $table->integer('current_stock')->default(0);
            $table->integer('minimum_stock')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('category_id');
            $table->index(['active', 'current_stock']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('type'); // entrada | saida (App\Enums\StockMovementType)
            $table->unsignedInteger('quantity');
            $table->string('reason')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['product_id', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
