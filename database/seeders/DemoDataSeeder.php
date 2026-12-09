<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * SAMPLE DATA used by the automated tests: demo roles, users and a 15-item catalog.
 * Never run this on the live database; the real catalog comes from the Google Sheet.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            CategorySeeder::class,
            SupplierSeeder::class,
            ProjectSeeder::class,
            ItemSeeder::class,
        ]);
    }
}
