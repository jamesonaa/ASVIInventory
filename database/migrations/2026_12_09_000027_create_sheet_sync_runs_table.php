<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sheet_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->json('counts')->nullable();
            $table->json('errors')->nullable();
            $table->json('mismatches')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheet_sync_runs');
    }
};
