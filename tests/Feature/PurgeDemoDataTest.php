<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurgeDemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_demo_keeps_users_and_roles_and_empties_catalog(): void
    {
        $this->seed(DemoDataSeeder::class);
        $users = User::query()->count();

        $this->artisan('asvi:purge-demo', ['--force' => true])->assertExitCode(0);

        $this->assertSame(0, Item::withTrashed()->count());
        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, Supplier::query()->count());
        $this->assertSame(0, Project::query()->count());
        $this->assertSame(0, StockTransaction::query()->count());
        $this->assertSame($users, User::query()->count());
        $this->assertSame(3, Role::query()->count());
    }

    public function test_purge_asks_for_confirmation(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->artisan('asvi:purge-demo')
            ->expectsConfirmation('Delete ALL items, categories, suppliers, projects and stock records listed above?', 'no')
            ->assertExitCode(1);

        $this->assertSame(15, Item::query()->count());
    }

    public function test_production_seeder_has_no_demo_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Item::query()->count());
        $this->assertSame(0, Category::query()->count());
        $this->assertTrue(User::query()->where('email', 'admin@apollosolar.local')->exists());
        $this->assertTrue(User::query()->where('email', 'sheet-sync@apollosolar.local')->where('is_active', false)->exists());
    }
}
