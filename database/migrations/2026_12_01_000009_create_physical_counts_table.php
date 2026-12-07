<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('physical_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_number', 50)->unique();
            $table->foreignId('item_id')
                ->constrained('items')
                ->restrictOnDelete();
            $table->foreignId('counted_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->decimal('system_quantity', 12, 2);
            $table->decimal('counted_quantity', 12, 2);
            $table->decimal('variance', 12, 2);
            $table->enum('status', ['draft', 'reconciled'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamp('counted_at');
            $table->foreignId('stock_transaction_id')
                ->nullable()
                ->constrained('stock_transactions')
                ->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('counted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('physical_counts');
    }
};
