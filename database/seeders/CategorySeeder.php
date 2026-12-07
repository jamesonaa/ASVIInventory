<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        // SAMPLE DATA: Realistic solar inventory categories with 3-letter SKU codes and subcategories.
        $categories = [
            [
                'name' => 'Solar Panels',
                'code' => 'PNL',
                'description' => 'Monocrystalline and bifacial photovoltaic modules.',
                'subcategories' => ['Monocrystalline', 'Bifacial'],
            ],
            [
                'name' => 'Inverters',
                'code' => 'INV',
                'description' => 'Grid-tie, hybrid, and off-grid solar inverters.',
                'subcategories' => ['Hybrid Inverters', 'Grid-Tie Inverters'],
            ],
            [
                'name' => 'Batteries & Storage',
                'code' => 'BAT',
                'description' => 'LiFePO4 battery packs and energy storage racks.',
                'subcategories' => ['Rack-Mount LiFePO4', 'Wall-Mount LiFePO4'],
            ],
            [
                'name' => 'Cables & Conduits',
                'code' => 'CBL',
                'description' => 'PV solar cables, AC wiring, MC4 connectors, and conduits.',
                'subcategories' => ['PV Solar Cables', 'Connectors & Lugs'],
            ],
            [
                'name' => 'Mounting & Racking',
                'code' => 'MNT',
                'description' => 'Aluminum rails, roof hooks, mid/end clamps, and splices.',
                'subcategories' => ['Rails', 'Clamps & Brackets'],
            ],
            [
                'name' => 'Breakers & Protection',
                'code' => 'BRK',
                'description' => 'DC/AC breakers, surge protection devices, and combiners.',
                'subcategories' => ['DC Breakers', 'Surge Protection'],
            ],
        ];

        foreach ($categories as $categoryData) {
            $category = Category::query()->updateOrCreate(
                ['code' => $categoryData['code']],
                ['name' => $categoryData['name'], 'description' => $categoryData['description']]
            );

            foreach ($categoryData['subcategories'] as $subName) {
                Subcategory::query()->firstOrCreate([
                    'category_id' => $category->id,
                    'name' => $subName,
                ]);
            }
        }
    }
}
