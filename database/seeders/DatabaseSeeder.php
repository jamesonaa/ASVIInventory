<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production seed: roles, the default accounts and the Google Sheet Sync account.
     * The catalog (items, categories, suppliers, projects) comes from the Google Sheet:
     * run `php artisan asvi:sync-sheet`. Demo catalog data lives in DemoDataSeeder (tests only).
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            SheetSyncUserSeeder::class,
        ]);
    }
}
