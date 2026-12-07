<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('subcategory_id')
                ->nullable()
                ->after('category_id')
                ->constrained('subcategories')
                ->nullOnDelete();
            $table->string('model', 100)
                ->nullable()
                ->after('brand');
            $table->decimal('reorder_qty', 12, 2)
                ->nullable()
                ->after('min_stock_level');
            $table->foreignId('default_supplier_id')
                ->nullable()
                ->after('old_name')
                ->constrained('suppliers')
                ->nullOnDelete();

            $table->index('model');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropForeign(['subcategory_id']);
            $table->dropForeign(['default_supplier_id']);
            $table->dropIndex(['model']);
            $table->dropColumn(['subcategory_id', 'model', 'reorder_qty', 'default_supplier_id']);
        });
    }
};
