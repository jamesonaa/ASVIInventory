<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops three empty tables left over from the removed Issue / Release and Return & Adjustment
 * modules (approved by the owner on 2026-12-11; database backed up first). down() recreates them
 * as the original migrations (2026_12_01_000017 and 2026_12_01_000024) did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('issue_draft_items');
        Schema::dropIfExists('issue_drafts');
        Schema::dropIfExists('stock_correction_requests');
    }

    public function down(): void
    {
        Schema::create('stock_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->enum('direction', ['add', 'remove']);
            $table->decimal('quantity', 12, 2);
            $table->string('reason', 100);
            $table->text('notes');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 255)->nullable();
            $table->foreignId('stock_transaction_id')->nullable()->constrained('stock_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('issue_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('material_request_id')->nullable()->constrained('material_requests')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('released_to_name', 120)->nullable();
            $table->date('released_date');
            $table->enum('status', ['pending_approval', 'approved', 'rejected', 'cancelled'])->default('pending_approval');
            $table->text('notes')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('delivery_receipt_id')->nullable()->constrained('delivery_receipts')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('released_date');
        });

        Schema::create('issue_draft_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_draft_id')->constrained('issue_drafts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('material_request_item_id')->nullable()->constrained('material_request_items')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->timestamps();
        });
    }
};
