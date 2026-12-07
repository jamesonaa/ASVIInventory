<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 50)->unique();
            $table->foreignId('requested_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('project_site', 150);
            $table->enum('status', [
                'pending',
                'approved',
                'partially_issued',
                'issued',
                'rejected',
                'cancelled',
            ])->default('pending');
            $table->date('needed_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('needed_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_requests');
    }
};
