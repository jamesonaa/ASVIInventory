<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase Orders (entered by Admin) and the receipts warehouse staff post against them.
 * A receipt is written to the Google Sheet "Deliveries" tab; the sheet stays the master copy of stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Warehouse Staff role: sees only the warehouse dashboard and receiving.
        if (! DB::table('roles')->where('slug', 'warehouse')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Warehouse Staff',
                'slug' => 'warehouse',
                'description' => 'Warehouse personnel: own dashboard (Incoming, Count, Outgoing) and receiving deliveries against Purchase Orders.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 60)->unique();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('status', 20)->default('open'); // open, partial, received, cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('quantity_ordered', 12, 2);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['purchase_order_id', 'item_id']);
        });

        Schema::create('purchase_order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->date('received_date');
            $table->text('comment')->nullable();
            $table->boolean('scan_confirmed')->default(false);
            $table->string('idempotency_key', 64)->unique();
            $table->string('sheet_range', 60)->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_receipt_id')->constrained('purchase_order_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_receipt_lines');
        Schema::dropIfExists('purchase_order_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
