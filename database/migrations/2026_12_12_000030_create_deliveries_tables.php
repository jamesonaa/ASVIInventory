<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deliver flow for warehouse staff: clients, deliveries (one per client) with their items,
 * and the dispatch schedule. Items are set aside (reserved) when the delivery is made and
 * written to the Google Sheet "Issued" tab when the delivery is dispatched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('contact_person', 120)->nullable();
            $table->string('contact_mobile', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('delivery_no', 30)->unique();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->string('status', 20)->default('pending'); // pending, scheduled, dispatched, cancelled
            $table->string('batch_key', 64)->index();
            $table->date('dispatch_date')->nullable();
            $table->string('dispatch_time', 5)->nullable();
            $table->string('vehicle', 60)->nullable();
            $table->string('driver', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('sheet_range', 60)->nullable();
            $table->timestamps();

            $table->index(['status', 'dispatch_date']);
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->timestamps();

            $table->unique(['delivery_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('clients');
    }
};
