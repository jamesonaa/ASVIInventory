<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('request_number')->constrained('projects')->restrictOnDelete();
            $table->string('project_site', 150)->nullable()->change();
            $table->foreignId('crew_lead_id')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->after('crew_lead_id')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('approved_at');
            $table->string('rejection_reason', 255)->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropForeign(['crew_lead_id']);
            $table->dropForeign(['rejected_by']);
            $table->dropColumn(['project_id', 'crew_lead_id', 'rejected_by', 'rejected_at', 'rejection_reason']);
            $table->string('project_site', 150)->nullable(false)->change();
        });
    }
};
