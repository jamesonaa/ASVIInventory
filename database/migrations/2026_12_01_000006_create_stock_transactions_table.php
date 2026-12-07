<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')
                ->constrained('items')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('supplier_id')
                ->nullable()
                ->constrained('suppliers')
                ->nullOnDelete();
            $table->enum('type', ['receive', 'issue', 'return', 'adjustment', 'count']);
            $table->decimal('quantity', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_opening_balance')->default(false);
            $table->timestamps();

            $table->index(['item_id', 'created_at']);
            $table->index('type');
            $table->index('is_opening_balance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transactions');
    }
};
