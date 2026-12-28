<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Job order to RFQ: a project owner hands over a job order with its BOQ, in-stock items are set aside,
 * the secretary books it and asks suppliers to quote for the rest. Only adds tables and columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('email', 150)->nullable();
            $table->string('site_address', 255)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('job_orders', function (Blueprint $table) {
            $table->id();
            $table->string('job_order_no', 60)->unique();
            $table->string('project_no', 30)->unique();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('draft')->index(); // draft, handed_over, returned, booked, cancelled
            $table->unsignedInteger('revision')->default(1);
            $table->string('client_name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('contact_mobile', 40)->nullable();
            $table->string('client_email', 150)->nullable();
            $table->string('client_address', 255)->nullable();
            $table->string('site_address', 255)->nullable();
            $table->string('description', 255)->nullable();
            $table->date('target_date')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('conforme_path', 255)->nullable();
            $table->string('conforme_name', 255)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->timestamp('handed_over_at')->nullable();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('booked_at')->nullable();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->string('return_reason', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('job_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('section', 80)->nullable();
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 255);
            $table->string('unit', 20);
            $table->decimal('quantity', 12, 4);                     // exactly as on the BOQ
            $table->decimal('quantity_needed', 12, 2);              // rounded up to what can be issued or bought
            $table->decimal('quantity_reserved', 12, 2)->default(0); // set aside, not yet on a delivery
            $table->decimal('quantity_delivered', 12, 2)->default(0); // put on a delivery (planned or dispatched)
            $table->timestamps();

            $table->index(['job_order_id', 'position']);
        });

        Schema::create('job_order_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->unsignedInteger('revision'); // the revision these lines belonged to
            $table->string('reason', 500);       // why it was replaced
            $table->json('lines');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['job_order_id', 'revision']);
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('job_order_id')->nullable()->constrained('job_orders')->restrictOnDelete();
        });

        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no', 30)->unique();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('status', 20)->default('draft'); // draft, sent, replied, cancelled
            $table->date('reply_by')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('quote_no', 60)->nullable();
            $table->date('quote_date')->nullable();
            $table->string('vat_mode', 20)->nullable();     // how the supplier's unit prices are stated
            $table->string('reply_notes', 1000)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['job_order_id', 'status']);
        });

        Schema::create('rfq_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->string('line_key', 60); // same item on several suppliers' RFQs has the same key
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 255);
            $table->string('spec', 500)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 20);
            $table->decimal('unit_price', 14, 2)->nullable();
            $table->string('warranty', 120)->nullable();
            $table->timestamps();

            $table->unique(['rfq_id', 'line_key']);
        });

        Schema::create('rfq_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->string('send_key', 64)->unique(); // one press of Send = one email
            $table->string('to_address', 150);
            $table->string('cc_address', 150)->nullable();
            $table->string('subject', 200);
            $table->text('body');
            $table->string('status', 20); // sending, sent, failed
            $table->string('error', 500)->nullable();
            $table->string('message_id', 120)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('rfq_id')->nullable()->constrained('rfqs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('rfq_id'));
        Schema::table('deliveries', fn (Blueprint $table) => $table->dropConstrainedForeignId('job_order_id'));
        Schema::dropIfExists('rfq_emails');
        Schema::dropIfExists('rfq_lines');
        Schema::dropIfExists('rfqs');
        Schema::dropIfExists('job_order_revisions');
        Schema::dropIfExists('job_order_lines');
        Schema::dropIfExists('job_orders');
        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['email', 'site_address']);
        });
    }
};
