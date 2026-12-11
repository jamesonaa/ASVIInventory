<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\PhysicalCountSession;
use App\Models\StockTransaction;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhysicalCountAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests cover the Material Request and Physical Count modules, which are hidden by
        // default (config/inventory.php "modules"); switch them on to keep testing their rules.
        config(['inventory.modules.material_requests' => true, 'inventory.modules.physical_count' => true]);
        $this->seed(DemoDataSeeder::class);
    }

    public function test_blind_count_hides_system_quantity_skips_blank_rows_and_admin_approves_or_rejects_variances(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand
        $panel2 = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail(); // 12 on hand
        $cable = Item::query()->where('sku', 'ASVI-CBL-0001')->firstOrFail(); // 450.5 on hand

        // Blind count view must not expose system quantities in view items
        $indexRes = $this->actingAs($staff)->get(route('physical-count.index'));
        $indexRes->assertStatus(200);
        $viewItems = $indexRes->viewData('items');
        $firstViewItem = $viewItems->firstWhere('id', $panel->id);
        $this->assertArrayNotHasKey('current_stock', $firstViewItem->getAttributes());

        // Submit blind count: panel1 = 60 (-4 variance), panel2 = 12 (0 variance), cable = '' (skipped)
        $this->actingAs($staff)->post(route('physical-count.store'), [
            'count_date' => now()->toDateString(),
            'notes' => 'Cycle count A',
            'counts' => [
                $panel->id => '60',
                $panel2->id => '12',
                $cable->id => '',
            ],
        ])->assertRedirect();

        $session = PhysicalCountSession::query()->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^PC-\d{4}-\d{4}$/', $session->session_number);
        $this->assertCount(2, $session->counts); // cable skipped

        $countWithVariance = $session->counts()->where('item_id', $panel->id)->firstOrFail();
        $countZero = $session->counts()->where('item_id', $panel2->id)->firstOrFail();
        $this->assertSame(PhysicalCount::APPROVAL_PENDING, $countWithVariance->approval_status);
        $this->assertSame('-4.00', $countWithVariance->variance);
        $this->assertSame(PhysicalCount::APPROVAL_APPROVED, $countZero->approval_status);

        // Stock has NOT changed yet
        $this->assertSame('64.00', $panel->fresh()->current_stock);

        // Staff cannot approve or reject
        $this->actingAs($staff)->post(route('physical-count.counts.approve', $countWithVariance))->assertStatus(403);
        $this->actingAs($staff)->post(route('physical-count.counts.reject', $countWithVariance), ['review_notes' => 'Recount'])->assertStatus(403);

        // Simulate stock moving after count was recorded -> warning appears on show page
        $countWithVariance->update(['counted_at' => now()->subMinutes(5)]);
        $panel->recordTransaction([
            'type' => StockTransaction::TYPE_RECEIVE,
            'quantity' => 1,
            'user_id' => $admin->id,
            'reference' => 'LATE-RCV',
        ]);
        $this->actingAs($admin)->get(route('physical-count.show', $session))
            ->assertStatus(200)
            ->assertSee('Stock moved after count was recorded');

        // Admin approves variance -> posts count adjustment (-4) to current_stock (65 - 4 = 61)
        $this->actingAs($admin)->post(route('physical-count.counts.approve', $countWithVariance))
            ->assertSessionHas('success');

        $this->assertSame('61.00', $panel->fresh()->current_stock);
        $this->assertSame(PhysicalCount::APPROVAL_APPROVED, $countWithVariance->fresh()->approval_status);
        $this->assertSame(PhysicalCountSession::STATUS_COMPLETED, $session->fresh()->status);

        // Second count rejection flow
        $this->actingAs($staff)->post(route('physical-count.store'), [
            'count_date' => now()->toDateString(),
            'counts' => [$panel2->id => '9'],
        ]);
        $session2 = PhysicalCountSession::query()->latest('id')->firstOrFail();
        $rejectTarget = $session2->counts()->firstOrFail();

        $this->actingAs($admin)->post(route('physical-count.counts.reject', $rejectTarget), ['review_notes' => ''])
            ->assertSessionHasErrors('review_notes');
        $this->actingAs($admin)->post(route('physical-count.counts.reject', $rejectTarget), ['review_notes' => 'Recount bin B'])
            ->assertSessionHas('success');
        $this->assertSame('12.00', $panel2->fresh()->current_stock);
    }

    public function test_transaction_history_filters_csv_formula_escaping_and_admin_reverse(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand

        // Crew Lead gets 403 on Physical Count & Transaction History
        $this->actingAs($crewLead)->get(route('physical-count.index'))->assertStatus(403);
        $this->actingAs($crewLead)->get(route('transaction-history.index'))->assertStatus(403);
        $this->actingAs($crewLead)->get(route('transaction-history.export'))->assertStatus(403);

        // Create a transaction with formula-like notes to test CSV injection protection
        $tx = $panel->recordTransaction([
            'type' => StockTransaction::TYPE_RECEIVE,
            'quantity' => 5,
            'user_id' => $staff->id,
            'reference' => '=CMD|calc',
            'notes' => '+100 formula test',
        ]);
        $this->assertSame('69.00', $panel->fresh()->current_stock);

        // Filter search
        $this->actingAs($staff)->get(route('transaction-history.index', ['q' => '=CMD']))
            ->assertStatus(200)
            ->assertSee('ASVI-PNL-0001');

        // CSV export escapes leading = and +
        $csvRes = $this->actingAs($staff)->get(route('transaction-history.export', ['q' => '=CMD']));
        $csvRes->assertStatus(200);
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $csvContent);
        $this->assertStringContainsString("'+100 formula test", $csvContent);

        // Staff gets 403 on Reverse
        $this->actingAs($staff)->post(route('transaction-history.reverse', $tx), [
            'reversal_reason' => 'Mistake',
        ])->assertStatus(403);

        // Admin reverse requires reason
        $this->actingAs($admin)->post(route('transaction-history.reverse', $tx), [
            'reversal_reason' => '',
        ])->assertSessionHasErrors('reversal_reason');

        // Admin reverse succeeds -> restores stock (69 - 5 = 64) and blocks double reversal
        $this->actingAs($admin)->post(route('transaction-history.reverse', $tx), [
            'reversal_reason' => 'Entered wrong quantity',
        ])->assertSessionHas('success');

        $this->assertSame('64.00', $panel->fresh()->current_stock);
        $this->assertTrue($tx->fresh()->isReversed());

        $this->actingAs($admin)->post(route('transaction-history.reverse', $tx), [
            'reversal_reason' => 'Second reversal',
        ])->assertSessionHas('error');

        // Reversal that would make stock negative is blocked
        $openingTx = $panel->stockTransactions()->where('is_opening_balance', true)->firstOrFail();
        $panel->recordTransaction([
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 50,
            'user_id' => $admin->id,
            'reference' => 'BIG-ISSUE',
        ]); // now 14 on hand; reversing opening 64 would go to -50
        $this->actingAs($admin)->post(route('transaction-history.reverse', $openingTx), [
            'reversal_reason' => 'Should fail negative',
        ])->assertSessionHas('error');
        $this->assertSame('14.00', $panel->fresh()->current_stock);
    }
}
