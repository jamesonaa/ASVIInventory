<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The price expected from the supplier (pricelist or typed in), next to what they really quote. Never on the RFQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rfq_lines', function (Blueprint $table) {
            $table->decimal('list_price', 14, 2)->nullable();
            $table->string('list_price_note', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rfq_lines', fn (Blueprint $table) => $table->dropColumn(['list_price', 'list_price_note']));
    }
};
