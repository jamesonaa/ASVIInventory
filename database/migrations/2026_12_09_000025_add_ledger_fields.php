<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('boq_part', 50)->nullable()->after('code');
        });

        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->string('source', 10)->default('app')->after('type');
            $table->string('sheet_tab', 30)->nullable()->after('source');
            $table->unsignedInteger('sheet_row')->nullable()->after('sheet_tab');
            $table->string('handled_by', 120)->nullable()->after('reference');
            $table->string('reason', 60)->nullable()->after('handled_by');

            $table->index('source');
            $table->unique(['sheet_tab', 'sheet_row']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->dropUnique(['sheet_tab', 'sheet_row']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'sheet_tab', 'sheet_row', 'handled_by', 'reason']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('boq_part');
        });
    }
};
