<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase Orders follow the company form ASVI-PO-01 (Rev. 0, Nov 2026):
 * tracking details, unit prices, and the supplier DR No. for every delivery received.
 * order_date is the form's "Date issued"; expected_date is its "Agreed delivery date".
 * New columns are nullable so POs entered before this change still open; the form requires them from now on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('job_order_no', 60)->nullable()->after('po_number');
            $table->string('pr_no', 60)->nullable()->after('job_order_no');
            $table->string('supplier_contact_person', 120)->nullable()->after('supplier_id');
            $table->string('supplier_contact_mobile', 40)->nullable()->after('supplier_contact_person');
            $table->string('supplier_address', 255)->nullable()->after('supplier_contact_mobile');
            $table->string('quotation_no', 60)->nullable()->after('supplier_address');
            $table->date('quotation_date')->nullable()->after('quotation_no');
            $table->string('deliver_to', 255)->nullable()->after('quotation_date');
            $table->string('payment_terms', 100)->nullable()->after('expected_date');
            $table->string('cheque_no', 60)->nullable()->after('payment_terms');
            $table->date('cheque_date')->nullable()->after('cheque_no');
            $table->string('site_contact', 150)->nullable()->after('cheque_date');
            $table->string('approved_by_name', 120)->nullable()->after('site_contact');
            $table->index('job_order_no');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->decimal('unit_price', 14, 2)->nullable()->after('quantity_ordered');
        });

        Schema::table('purchase_order_receipts', function (Blueprint $table) {
            $table->string('supplier_dr_no', 60)->nullable()->after('received_date');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_receipts', function (Blueprint $table) {
            $table->dropColumn('supplier_dr_no');
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropIndex(['job_order_no']);
            $table->dropColumn([
                'job_order_no', 'pr_no', 'supplier_contact_person', 'supplier_contact_mobile', 'supplier_address',
                'quotation_no', 'quotation_date', 'deliver_to', 'payment_terms', 'cheque_no', 'cheque_date',
                'site_contact', 'approved_by_name',
            ]);
        });
    }
};
