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
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_populate_roles_users_categories_suppliers_projects_items_and_opening_balances(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('categories', 6);
        $this->assertDatabaseCount('suppliers', 4);
        $this->assertDatabaseCount('projects', 5);
        $this->assertDatabaseCount('items', 15);
        $this->assertDatabaseCount('stock_transactions', 15);

        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasRole(Role::SLUG_ADMIN));

        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $this->assertSame('64.00', $panel->current_stock);
        $this->assertSame('In stock', $panel->stock_status);
        $this->assertFalse($panel->hasNonOpeningTransactions());

        $lowStockPanel = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail();
        $this->assertSame('Below minimum', $lowStockPanel->stock_status);

        $outOfStockSpd = Item::query()->where('sku', 'ASVI-BRK-0002')->firstOrFail();
        $this->assertSame('Out of stock', $outOfStockSpd->stock_status);

        $this->assertSame(2, Project::query()->where('status', Project::STATUS_ONGOING)->count());

        // Verify idempotency when seeded a second time.
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('items', 15);
        $this->assertDatabaseCount('projects', 5);
        $this->assertDatabaseCount('stock_transactions', 15);
    }

    public function test_item_stock_only_changes_via_transactions_and_guards_negative_balance(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $category = Category::query()->where('code', 'BRK')->firstOrFail();

        $item = Item::query()->create([
            'name' => 'Test Solar Fuse',
            'sku' => Item::generateNextSku($category),
            'category_id' => $category->id,
            'unit' => 'pc',
            'min_stock_level' => 5,
        ]);

        $this->assertSame('ASVI-BRK-0003', $item->sku);

        $item->recordTransaction([
            'type' => StockTransaction::TYPE_RECEIVE,
            'quantity' => 10,
            'user_id' => $admin->id,
            'supplier_id' => $supplier->id,
            'reference' => 'OPENING-BALANCE',
            'is_opening_balance' => true,
        ]);

        $this->assertSame('10.00', $item->fresh()->current_stock);
        $this->assertFalse($item->hasNonOpeningTransactions());

        $item->recordTransaction([
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 4,
            'user_id' => $admin->id,
            'reference' => 'SITE-01',
        ]);

        $this->assertSame('6.00', $item->fresh()->current_stock);
        $this->assertTrue($item->hasNonOpeningTransactions());

        $this->expectException(InvalidArgumentException::class);
        $item->recordTransaction([
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 99,
            'user_id' => $admin->id,
        ]);
    }

    public function test_ledger_columns_exist(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('stock_transactions', ['source', 'sheet_tab', 'sheet_row', 'handled_by', 'reason']));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('categories', 'boq_part'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('lookup_values'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('sheet_sync_runs'));
    }
}
