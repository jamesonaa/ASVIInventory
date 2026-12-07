<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('import_type', 30);
            $table->string('filename', 255);
            $table->unsignedInteger('rows_imported');
            $table->timestamps();

            $table->index('import_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_logs');
    }
};
