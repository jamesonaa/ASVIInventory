<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

        Schema::table('delivery_receipts', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('released_by')->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_receipts', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn(['created_by', 'approved_by', 'approved_at']);
        });

        Schema::dropIfExists('issue_draft_items');
        Schema::dropIfExists('issue_drafts');
    }
};
