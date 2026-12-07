<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('brand', 100)->nullable()->after('category_id');
            $table->string('spec', 255)->nullable()->after('brand');
            $table->string('old_name', 150)->nullable()->after('spec');
            $table->decimal('reserved_stock', 12, 2)->default(0)->after('current_stock');
            $table->decimal('quarantine_stock', 12, 2)->default(0)->after('reserved_stock');

            $table->index('brand');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['brand']);
            $table->dropColumn(['brand', 'spec', 'old_name', 'reserved_stock', 'quarantine_stock']);
        });
    }
};
