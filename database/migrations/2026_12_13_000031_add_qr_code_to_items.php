<?php

use App\Models\Item;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permanent QR identifier for every item (e.g. ASVI-QR-7K3M9P2X). The QR image encodes only this value.
 * Existing items, including archived ones, get one now; new items get one when they are created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('qr_code', 32)->nullable()->after('sku');
        });

        $used = [];
        DB::table('items')->whereNull('qr_code')->orderBy('id')->select('id')->chunkById(500, function ($rows) use (&$used): void {
            foreach ($rows as $row) {
                do {
                    $code = Item::randomQrCode();
                } while (isset($used[$code]));
                $used[$code] = true;
                DB::table('items')->where('id', $row->id)->update(['qr_code' => $code]);
            }
        });

        Schema::table('items', function (Blueprint $table) {
            $table->unique('qr_code');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropUnique(['qr_code']);
            $table->dropColumn('qr_code');
        });
    }
};
