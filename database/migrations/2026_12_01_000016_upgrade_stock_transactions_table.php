<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('supplier_id')->constrained('projects')->nullOnDelete();
            $table->foreignId('supplier_receipt_id')->nullable()->after('project_id')->constrained('supplier_receipts')->nullOnDelete();
            $table->foreignId('material_request_id')->nullable()->after('supplier_receipt_id')->constrained('material_requests')->nullOnDelete();
            $table->foreignId('delivery_receipt_id')->nullable()->after('material_request_id')->constrained('delivery_receipts')->nullOnDelete();
            $table->decimal('unit_cost', 12, 2)->nullable()->after('balance_after');
            $table->date('transaction_date')->nullable()->after('unit_cost');
            $table->string('condition', 20)->nullable()->after('is_opening_balance');
            $table->boolean('is_quarantine')->default(false)->after('condition');
            $table->foreignId('reversed_transaction_id')->nullable()->after('is_quarantine')->constrained('stock_transactions')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->after('reversed_transaction_id')->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable()->after('reversed_by');
            $table->string('reversal_reason', 255)->nullable()->after('reversed_at');

            $table->index('transaction_date');
            $table->index('is_quarantine');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropForeign(['supplier_receipt_id']);
            $table->dropForeign(['material_request_id']);
            $table->dropForeign(['delivery_receipt_id']);
            $table->dropForeign(['reversed_transaction_id']);
            $table->dropForeign(['reversed_by']);
            $table->dropIndex(['transaction_date']);
            $table->dropIndex(['is_quarantine']);
            $table->dropColumn([
                'project_id',
                'supplier_receipt_id',
                'material_request_id',
                'delivery_receipt_id',
                'unit_cost',
                'transaction_date',
                'condition',
                'is_quarantine',
                'reversed_transaction_id',
                'reversed_by',
                'reversed_at',
                'reversal_reason',
            ]);
        });
    }
};
