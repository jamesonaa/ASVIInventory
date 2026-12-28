<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Areas ticked for this account (App\Support\Access); null = the usual ones of its role.
        Schema::table('users', fn (Blueprint $table) => $table->json('access')->nullable()->after('role_id'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('access'));
    }
};
