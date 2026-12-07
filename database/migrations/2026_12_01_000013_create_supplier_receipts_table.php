<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('dr_number', 100)->nullable();
            $table->date('received_date');
            $table->boolean('is_opening_balance')->default(false);
            $table->boolean('is_direct_purchase')->default(false);
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'dr_number']);
            $table->index('received_date');
            $table->index('is_opening_balance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_receipts');
    }
};
