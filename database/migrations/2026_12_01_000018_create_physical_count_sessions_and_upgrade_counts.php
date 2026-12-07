<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('physical_count_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_number', 50)->unique();
            $table->date('count_date');
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('conducted_by')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['submitted', 'partially_reviewed', 'completed'])->default('submitted');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('count_date');
            $table->index('status');
        });

        Schema::table('physical_counts', function (Blueprint $table) {
            $table->foreignId('physical_count_session_id')
                ->nullable()
                ->after('count_number')
                ->constrained('physical_count_sessions')
                ->cascadeOnDelete();
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])
                ->default('pending')
                ->after('status');
            $table->foreignId('reviewed_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_notes', 255)->nullable()->after('reviewed_at');

            $table->index('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('physical_counts', function (Blueprint $table) {
            $table->dropForeign(['physical_count_session_id']);
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex(['approval_status']);
            $table->dropColumn([
                'physical_count_session_id',
                'approval_status',
                'reviewed_by',
                'reviewed_at',
                'review_notes',
            ]);
        });

        Schema::dropIfExists('physical_count_sessions');
    }
};
