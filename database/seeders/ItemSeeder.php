<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\Subcategory;
use App\Models\Supplier;
use App\Models\SupplierReceipt;
use App\Models\User;
use Illuminate\Database\Seeder;

class ItemSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::query()->pluck('id', 'code');
        $subcategories = Subcategory::query()->get()->keyBy(fn (Subcategory $s) => $s->category_id.'|'.$s->name);
        $adminUser = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $suppliers = Supplier::query()->orderBy('id')->get();
        $defaultSupplier = $suppliers->first();

        // SAMPLE DATA: 15 realistic solar inventory items with ASVI-{CAT3}-{NNNN} SKUs.
        $sampleItems = [
            [
                'sku' => 'ASVI-PNL-0001',
                'name' => '550W Monocrystalline Solar Panel (Sample)',
                'category_code' => 'PNL',
                'subcategory' => 'Monocrystalline',
                'brand' => 'JA Solar',
                'model' => 'JAM72S30-550/MR',
                'spec' => '550W Half-Cut PERC Mono',
                'old_name' => 'JAM72S30 550W Panel',
                'description' => 'Half-cut PERC 550W PV module for commercial and residential rooftops.',
                'unit' => 'pc',
                'min_stock_level' => 20,
                'reorder_qty' => 40,
                'opening_stock' => 64,
            ],
            [
                'sku' => 'ASVI-PNL-0002',
                'name' => '600W Bifacial Solar Panel (Sample)',
                'category_code' => 'PNL',
                'subcategory' => 'Bifacial',
                'brand' => 'Trina Solar',
                'model' => 'TSM-DEG20C.20-600',
                'spec' => '600W Dual-Glass N-Type',
                'old_name' => 'Vertex 600W Bifacial',
                'description' => 'Dual-glass N-type bifacial 600W solar module.',
                'unit' => 'pc',
                'min_stock_level' => 15,
                'reorder_qty' => 30,
                'opening_stock' => 12,
            ],
            [
                'sku' => 'ASVI-INV-0001',
                'name' => '5kW Hybrid Solar Inverter 48V (Sample)',
                'category_code' => 'INV',
                'subcategory' => 'Hybrid Inverters',
                'brand' => 'Deye',
                'model' => 'SUN-5K-SG03LP1-EU',
                'spec' => '5kW 1P Dual-MPPT 48V',
                'old_name' => 'SUN-5K-SG03LP1',
                'description' => 'Single-phase 5kW hybrid inverter with dual MPPT and Wi-Fi monitoring.',
                'unit' => 'pc',
                'min_stock_level' => 4,
                'reorder_qty' => 6,
                'opening_stock' => 9,
            ],
            [
                'sku' => 'ASVI-INV-0002',
                'name' => '10kW Three-Phase Grid-Tie Inverter (Sample)',
                'category_code' => 'INV',
                'subcategory' => 'Grid-Tie Inverters',
                'brand' => 'Solis',
                'model' => 'S5-GR3P10K',
                'spec' => '10kW 3P On-Grid String',
                'old_name' => 'Solis-3P10K-4G',
                'description' => 'Commercial 3-phase on-grid string inverter.',
                'unit' => 'pc',
                'min_stock_level' => 3,
                'reorder_qty' => 4,
                'opening_stock' => 2,
            ],
            [
                'sku' => 'ASVI-INV-0003',
                'name' => '8kW Split-Phase Hybrid Inverter (Sample)',
                'category_code' => 'INV',
                'subcategory' => 'Hybrid Inverters',
                'brand' => 'Deye',
                'model' => 'SUN-8K-SG01LP1-EU',
                'spec' => '8kW Split-Phase 48V',
                'old_name' => null,
                'description' => 'Heavy-duty 8kW hybrid inverter for off-grid backup sites.',
                'unit' => 'pc',
                'min_stock_level' => 2,
                'reorder_qty' => 4,
                'opening_stock' => 0,
            ],
            [
                'sku' => 'ASVI-BAT-0001',
                'name' => '51.2V 100Ah LiFePO4 Battery Module (Sample)',
                'category_code' => 'BAT',
                'subcategory' => 'Rack-Mount LiFePO4',
                'brand' => 'Pylontech',
                'model' => 'US5000',
                'spec' => '5.12kWh Rack Mount',
                'old_name' => 'US5000 Pack',
                'description' => '5.12kWh rack-mounted lithium iron phosphate battery pack.',
                'unit' => 'pc',
                'min_stock_level' => 5,
                'reorder_qty' => 8,
                'opening_stock' => 11,
            ],
            [
                'sku' => 'ASVI-BAT-0002',
                'name' => '51.2V 200Ah Wall-Mount Battery 10kWh (Sample)',
                'category_code' => 'BAT',
                'subcategory' => 'Wall-Mount LiFePO4',
                'brand' => 'Dyness',
                'model' => 'Powerbox Pro 10.24',
                'spec' => '10.24kWh Wall Mount LiFePO4',
                'old_name' => null,
                'description' => '10.24kWh wall-mounted LiFePO4 energy storage system.',
                'unit' => 'pc',
                'min_stock_level' => 3,
                'reorder_qty' => 5,
                'opening_stock' => 3,
            ],
            [
                'sku' => 'ASVI-CBL-0001',
                'name' => '6mm2 PV Solar Cable Red (Sample)',
                'category_code' => 'CBL',
                'subcategory' => 'PV Solar Cables',
                'brand' => 'Helukabel',
                'model' => 'SOLARFLEX-X-6RD',
                'spec' => '6mm2 1500V DC Red',
                'old_name' => 'PV Cable 6mm Red',
                'description' => 'TUV-certified double-insulated 1500V DC solar cable, red.',
                'unit' => 'm',
                'min_stock_level' => 200,
                'reorder_qty' => 300,
                'opening_stock' => 450.5,
            ],
            [
                'sku' => 'ASVI-CBL-0002',
                'name' => '6mm2 PV Solar Cable Black 100m (Sample)',
                'category_code' => 'CBL',
                'subcategory' => 'PV Solar Cables',
                'brand' => 'Helukabel',
                'model' => 'SOLARFLEX-X-6BK-100',
                'spec' => '6mm2 1500V DC Black 100m',
                'old_name' => null,
                'description' => 'TUV-certified double-insulated 1500V DC solar cable, black roll.',
                'unit' => 'roll',
                'min_stock_level' => 6,
                'reorder_qty' => 10,
                'opening_stock' => 15,
            ],
            [
                'sku' => 'ASVI-CBL-0003',
                'name' => 'MC4 Solar Connector Set IP68 (Sample)',
                'category_code' => 'CBL',
                'subcategory' => 'Connectors & Lugs',
                'brand' => 'Staubli',
                'model' => 'PV-KBT4/KST4-UR',
                'spec' => 'IP68 Male/Female 1500V',
                'old_name' => 'MC4 Pair',
                'description' => 'Male and female IP68 waterproof PV connector set.',
                'unit' => 'set',
                'min_stock_level' => 50,
                'reorder_qty' => 100,
                'opening_stock' => 180,
            ],
            [
                'sku' => 'ASVI-MNT-0001',
                'name' => 'Aluminum Mounting Rail 4.2m (Sample)',
                'category_code' => 'MNT',
                'subcategory' => 'Rails',
                'brand' => 'SunRail',
                'model' => 'SR-4200-T5',
                'spec' => '6005-T5 Anodized 4200mm',
                'old_name' => 'Solar Rail 4.2m',
                'description' => 'Anodized 6005-T5 aluminum solar mounting rail, 4200mm length.',
                'unit' => 'pc',
                'min_stock_level' => 25,
                'reorder_qty' => 50,
                'opening_stock' => 70,
            ],
            [
                'sku' => 'ASVI-MNT-0002',
                'name' => 'Adjustable Mid Clamp 30-40mm (Sample)',
                'category_code' => 'MNT',
                'subcategory' => 'Clamps & Brackets',
                'brand' => 'SunRail',
                'model' => 'SR-MC-3040',
                'spec' => '30-40mm Anodized SS Bolt',
                'old_name' => 'Mid Clamp Universal',
                'description' => 'Aluminum mid clamp with stainless steel bolt for framed modules.',
                'unit' => 'pc',
                'min_stock_level' => 80,
                'reorder_qty' => 150,
                'opening_stock' => 240,
            ],
            [
                'sku' => 'ASVI-MNT-0003',
                'name' => 'End Clamp 35mm Box of 50 (Sample)',
                'category_code' => 'MNT',
                'subcategory' => 'Clamps & Brackets',
                'brand' => 'SunRail',
                'model' => 'SR-EC-35-B50',
                'spec' => '35mm Anodized Box/50',
                'old_name' => null,
                'description' => 'Box of 50 anodized 35mm aluminum end clamps.',
                'unit' => 'box',
                'min_stock_level' => 5,
                'reorder_qty' => 10,
                'opening_stock' => 3,
            ],
            [
                'sku' => 'ASVI-BRK-0001',
                'name' => '2P 1000V DC MCB 32A Breaker (Sample)',
                'category_code' => 'BRK',
                'subcategory' => 'DC Breakers',
                'brand' => 'CHINT',
                'model' => 'NB1-63DC-2P-32A',
                'spec' => 'NB1-63DC 2P 1000V 32A',
                'old_name' => 'DC Breaker 32A',
                'description' => 'DIN-rail 2-pole DC miniature circuit breaker for PV strings.',
                'unit' => 'pc',
                'min_stock_level' => 10,
                'reorder_qty' => 20,
                'opening_stock' => 26,
            ],
            [
                'sku' => 'ASVI-BRK-0002',
                'name' => 'DC Surge Protection Device 1000V Type 2 (Sample)',
                'category_code' => 'BRK',
                'subcategory' => 'Surge Protection',
                'brand' => 'Suntree',
                'model' => 'SUP2-PV1000',
                'spec' => 'SUP2-PV 1000V 2P Type 2',
                'old_name' => 'DC SPD 1000V',
                'description' => '2-pole DC SPD arrester for PV array lightning protection.',
                'unit' => 'pc',
                'min_stock_level' => 8,
                'reorder_qty' => 15,
                'opening_stock' => 0,
            ],
        ];

        $openingReceipt = SupplierReceipt::query()->firstOrCreate(
            ['is_opening_balance' => true, 'dr_number' => null, 'supplier_id' => null],
            [
                'user_id' => $adminUser->id,
                'received_date' => now()->toDateString(),
                'is_direct_purchase' => false,
                'remarks' => 'Sample opening balance receipt created by ItemSeeder.',
            ]
        );

        foreach ($sampleItems as $data) {
            $categoryId = $categories[$data['category_code']];
            $subcategory = $subcategories->get($categoryId.'|'.$data['subcategory']);

            $item = Item::query()->firstOrCreate(
                ['sku' => $data['sku']],
                [
                    'name' => $data['name'],
                    'category_id' => $categoryId,
                    'subcategory_id' => $subcategory?->id,
                    'brand' => $data['brand'],
                    'model' => $data['model'],
                    'spec' => $data['spec'],
                    'old_name' => $data['old_name'],
                    'default_supplier_id' => $defaultSupplier?->id,
                    'description' => $data['description'],
                    'unit' => $data['unit'],
                    'min_stock_level' => $data['min_stock_level'],
                    'reorder_qty' => $data['reorder_qty'],
                    'current_stock' => 0,
                    'reserved_stock' => 0,
                    'quarantine_stock' => 0,
                    'is_active' => true,
                ]
            );

            // Backfill new columns on existing seeded items idempotently.
            $item->update([
                'subcategory_id' => $item->subcategory_id ?? $subcategory?->id,
                'model' => $item->model ?? $data['model'],
                'reorder_qty' => $item->reorder_qty ?? $data['reorder_qty'],
                'default_supplier_id' => $item->default_supplier_id ?? $defaultSupplier?->id,
            ]);

            if ($item->stockTransactions()->doesntExist()) {
                $item->recordTransaction([
                    'type' => StockTransaction::TYPE_RECEIVE,
                    'quantity' => $data['opening_stock'],
                    'user_id' => $adminUser->id,
                    'supplier_id' => $defaultSupplier?->id,
                    'supplier_receipt_id' => $openingReceipt->id,
                    'transaction_date' => now()->toDateString(),
                    'reference' => 'OPENING-BALANCE',
                    'notes' => 'Sample opening balance created by ItemSeeder.',
                    'is_opening_balance' => true,
                ]);
            }
        }
    }
}
