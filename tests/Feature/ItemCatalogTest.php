<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_staff_can_search_by_name_code_brand_spec_old_name_and_filter_chips(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        // Search by brand, model & old name
        $this->actingAs($staff)
            ->get(route('items.index', ['q' => 'JA Solar']))
            ->assertStatus(200)
            ->assertSee('ASVI-PNL-0001');

        $this->actingAs($staff)
            ->get(route('items.index', ['q' => 'S5-GR3P10K']))
            ->assertStatus(200)
            ->assertSee('ASVI-INV-0002');

        $this->actingAs($staff)
            ->get(route('items.index', ['q' => 'Solis-3P10K-4G']))
            ->assertStatus(200)
            ->assertSee('ASVI-INV-0002');

        // Filter chips: below_min & out_of_stock
        $this->actingAs($staff)
            ->get(route('items.index', ['status' => 'below_min']))
            ->assertStatus(200)
            ->assertSee('ASVI-PNL-0002')
            ->assertDontSee('ASVI-PNL-0001');

        $this->actingAs($staff)
            ->get(route('items.index', ['status' => 'out_of_stock']))
            ->assertStatus(200)
            ->assertSee('ASVI-BRK-0002')
            ->assertDontSee('ASVI-PNL-0001');
    }

    public function test_create_item_auto_generates_sku_and_enforces_unit_decimal_rules(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $panelCategory = Category::query()->where('code', 'PNL')->firstOrFail();
        $panelSubcategory = $panelCategory->subcategories()->firstOrFail();
        $cableCategory = Category::query()->where('code', 'CBL')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();

        $this->actingAs($staff)
            ->get(route('items.index'))
            ->assertStatus(200)
            ->assertSee('Code is assigned when you save')
            ->assertSee('addItemModal')
            ->assertSee('editItemModal');

        // Validation failure redirects back and auto-opens Add Item modal with errors
        $invalidRes = $this->actingAs($staff)
            ->from(route('items.index'))
            ->followingRedirects()
            ->post(route('items.store'), [
                '_form_context' => 'create_item',
                'name' => '450W Mono Solar Panel',
                'category_id' => $panelCategory->id,
                'unit' => 'pc',
                'min_stock_level' => 10,
                'reorder_qty' => 5.5,
                'initial_stock' => 12.5,
            ]);
        $invalidRes->assertStatus(200)
            ->assertSee('data-asvi-auto-open="true"', false)
            ->assertSee('Decimals are only allowed when the unit is m or kg.');

        // Decimals rejected for non-m/kg unit (pc)
        $this->actingAs($staff)
            ->post(route('items.store'), [
                'name' => '450W Mono Solar Panel',
                'category_id' => $panelCategory->id,
                'unit' => 'pc',
                'min_stock_level' => 10,
                'reorder_qty' => 5.5,
                'initial_stock' => 12.5,
            ])
            ->assertSessionHasErrors(['initial_stock', 'reorder_qty']);

        // Mismatched subcategory rejected
        $otherSub = $cableCategory->subcategories()->firstOrFail();
        $this->actingAs($staff)
            ->post(route('items.store'), [
                'name' => '450W Mono Solar Panel',
                'category_id' => $panelCategory->id,
                'subcategory_id' => $otherSub->id,
                'unit' => 'pc',
                'min_stock_level' => 10,
                'initial_stock' => 10,
            ])
            ->assertSessionHasErrors('subcategory_id');

        // Whole numbers succeed for pc and auto-generate ASVI-PNL-0003
        $this->actingAs($staff)
            ->post(route('items.store'), [
                'name' => '450W Mono Solar Panel',
                'category_id' => $panelCategory->id,
                'subcategory_id' => $panelSubcategory->id,
                'brand' => 'Canadian Solar',
                'model' => 'CS3W-450MS',
                'spec' => '450W Mono',
                'old_name' => 'CS3W-450',
                'default_supplier_id' => $supplier->id,
                'unit' => 'pc',
                'min_stock_level' => 10,
                'reorder_qty' => 20,
                'initial_stock' => 25,
            ])
            ->assertRedirect(route('items.index'))
            ->assertSessionHas('success');

        $createdPanel = Item::query()->where('sku', 'ASVI-PNL-0003')->firstOrFail();
        $this->assertSame('CS3W-450MS', $createdPanel->model);
        $this->assertSame($panelSubcategory->id, $createdPanel->subcategory_id);
        $this->assertSame('20.00', $createdPanel->reorder_qty);
        $this->assertSame($supplier->id, $createdPanel->default_supplier_id);
        $this->assertSame('25.00', $createdPanel->current_stock);
        $this->assertDatabaseHas('stock_transactions', [
            'item_id' => $createdPanel->id,
            'type' => StockTransaction::TYPE_RECEIVE,
            'quantity' => '25.00',
            'balance_after' => '25.00',
            'is_opening_balance' => 1,
        ]);

        // Decimals succeed for unit 'm' and auto-generate ASVI-CBL-0004
        $this->actingAs($staff)
            ->post(route('items.store'), [
                'name' => '10mm2 Copper Grounding Wire',
                'category_id' => $cableCategory->id,
                'unit' => 'm',
                'min_stock_level' => 25.5,
                'initial_stock' => 75.25,
            ])
            ->assertRedirect(route('items.index'));

        $createdWire = Item::query()->where('sku', 'ASVI-CBL-0004')->firstOrFail();
        $this->assertSame('75.25', $createdWire->current_stock);
    }

    public function test_updating_item_keeps_sku_and_stock_immutable(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $item = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($staff)
            ->put(route('items.update', $item), [
                'name' => '550W Monocrystalline Panel Updated',
                'sku' => 'TAMPERED-SKU',
                'category_id' => $item->category_id,
                'brand' => 'JA Solar',
                'spec' => '550W Updated',
                'old_name' => 'Old Panel Name',
                'unit' => $item->unit,
                'min_stock_level' => 30,
                'current_stock' => 9999,
                'is_active' => '1',
            ])
            ->assertRedirect(route('items.index'));

        $item->refresh();
        $this->assertSame('ASVI-PNL-0001', $item->sku);
        $this->assertSame('550W Monocrystalline Panel Updated', $item->name);
        $this->assertSame('30.00', $item->min_stock_level);
        $this->assertSame('64.00', $item->current_stock);
    }

    public function test_delete_block_deactivate_show_inactive_and_restore(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        // Item with only opening balance can be soft-deleted and then seen/restored via show_inactive.
        $deletable = Item::query()->where('sku', 'ASVI-BRK-0002')->firstOrFail();
        $this->actingAs($staff)
            ->delete(route('items.destroy', $deletable))
            ->assertRedirect(route('items.index'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted('items', ['id' => $deletable->id]);

        $afterDelete = $this->actingAs($staff)->get(route('items.index'));
        $afterDelete->assertSessionHasNoErrors();
        $this->assertFalse($afterDelete->viewData('items')->contains('id', $deletable->id));

        $this->actingAs($staff)
            ->get(route('items.index'))
            ->assertDontSee('ASVI-BRK-0002');

        $this->actingAs($staff)
            ->get(route('items.index', ['show_inactive' => 1]))
            ->assertSee('ASVI-BRK-0002')
            ->assertSee('Removed');

        $this->actingAs($staff)
            ->patch(route('items.restore', $deletable->id))
            ->assertSessionHas('success');
        $this->assertNotSoftDeleted('items', ['id' => $deletable->id]);

        // Item with non-opening transaction cannot be deleted.
        $protected = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $protected->recordTransaction([
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 4,
            'user_id' => $staff->id,
            'reference' => 'SITE-TEST-01',
        ]);

        $this->actingAs($staff)
            ->delete(route('items.destroy', $protected))
            ->assertRedirect(route('items.index'))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('items', ['id' => $protected->id]);

        $this->actingAs($staff)
            ->patch(route('items.toggle-active', $protected))
            ->assertSessionHas('success');
        $this->assertFalse($protected->fresh()->is_active);
    }

    public function test_crew_lead_can_view_catalog_but_gets_403_on_write_and_categories_suppliers(): void
    {
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $item = Item::query()->firstOrFail();

        $this->actingAs($crewLead)->get(route('items.index'))
            ->assertStatus(200)
            ->assertDontSee('Add Item')
            ->assertDontSee('editItemModal');
        $this->actingAs($crewLead)->get(route('items.show', $item))->assertStatus(200);

        $this->actingAs($crewLead)->post(route('items.store'), [])->assertStatus(403);
        $this->actingAs($crewLead)->put(route('items.update', $item), [])->assertStatus(403);
        $this->actingAs($crewLead)->delete(route('items.destroy', $item))->assertStatus(403);
        $this->actingAs($crewLead)->get(route('categories.index'))->assertStatus(403);
        $this->actingAs($crewLead)->get(route('suppliers.index'))->assertStatus(403);
    }

    public function test_staff_can_crud_categories_with_code_and_suppliers_with_safe_delete_checks(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        $this->actingAs($staff)->post(route('categories.store'), [
            'name' => 'Monitoring & Telemetry',
            'code' => 'mon',
            'description' => 'Smart meters and gateways',
        ])->assertRedirect(route('categories.index'));

        $newCategory = Category::query()->where('code', 'MON')->firstOrFail();
        $this->actingAs($staff)->put(route('categories.update', $newCategory), [
            'name' => 'Monitoring & Gateways',
            'code' => 'MON',
            'description' => 'Updated',
        ])->assertRedirect(route('categories.index'));

        $this->actingAs($staff)->delete(route('categories.destroy', $newCategory))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success');

        $usedCategory = Category::query()->where('code', 'PNL')->firstOrFail();
        $this->actingAs($staff)->delete(route('categories.destroy', $usedCategory))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');

        // Subcategory management inside Categories
        $this->actingAs($staff)->post(route('subcategories.store'), [
            'category_id' => $usedCategory->id,
            'name' => 'Flexible Panels',
        ])->assertRedirect(route('categories.index'))->assertSessionHas('success');

        $newSub = $usedCategory->subcategories()->where('name', 'Flexible Panels')->firstOrFail();
        $this->actingAs($staff)->delete(route('subcategories.destroy', $newSub))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success');

        $usedSub = $usedCategory->subcategories()->where('name', 'Monocrystalline')->firstOrFail();
        $this->actingAs($staff)->delete(route('subcategories.destroy', $usedSub))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');

        $this->actingAs($staff)->post(route('suppliers.store'), [
            'name' => 'Test Solar Supplier',
            'contact_person' => 'Alex Cruz',
            'email' => 'alex@example.com',
            'is_active' => '1',
        ])->assertRedirect(route('suppliers.index'));

        $newSupplier = Supplier::query()->where('name', 'Test Solar Supplier')->firstOrFail();
        $this->actingAs($staff)->delete(route('suppliers.destroy', $newSupplier))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('success');

        $usedSupplier = Supplier::query()->whereHas('stockTransactions')->firstOrFail();
        $this->actingAs($staff)->delete(route('suppliers.destroy', $usedSupplier))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('error');
    }
}
