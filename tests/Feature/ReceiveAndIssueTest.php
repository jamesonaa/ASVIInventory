<?php

namespace Tests\Feature;

use App\Models\DeliveryReceipt;
use App\Models\IssueDraft;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiveAndIssueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_staff_can_post_supplier_delivery_and_opening_balance_with_validations(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $cable = Item::query()->where('sku', 'ASVI-CBL-0001')->firstOrFail(); // unit: m

        // Future date rejected
        $this->actingAs($staff)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-9001',
            'received_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ])->assertSessionHasErrors('received_date');

        // Decimals rejected for 'pc' item
        $this->actingAs($staff)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-9001',
            'received_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5.5],
            ],
        ])->assertSessionHasErrors('lines.0.quantity');

        // Valid supplier delivery (whole pc + decimal m)
        $this->actingAs($staff)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-9001',
            'received_date' => now()->toDateString(),
            'remarks' => 'Delivered in good order',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10, 'unit_cost' => 6500],
                ['item_id' => $cable->id, 'quantity' => 25.5, 'unit_cost' => 120],
            ],
        ])->assertRedirect(route('receive-stock.index'))->assertSessionHas('success');

        $this->assertSame('74.00', $panel->fresh()->current_stock);
        $this->assertSame('476.00', $cable->fresh()->current_stock);

        // Duplicate DR from same supplier blocked
        $this->actingAs($staff)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-9001',
            'received_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('dr_number');

        // Opening balance tab post
        $this->actingAs($staff)->post(route('receive-stock.opening.store'), [
            'received_date' => now()->subDay()->toDateString(),
            'remarks' => 'Extra count batch',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 3],
            ],
        ])->assertRedirect(route('receive-stock.index', ['tab' => 'opening']))->assertSessionHas('success');

        $this->assertSame('77.00', $panel->fresh()->current_stock);
    }

    public function test_direct_purchase_is_atomic_has_zero_net_stock_and_creates_dr(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $stockBefore = $panel->current_stock;

        $this->actingAs($staff)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-DIRECT-100',
            'received_date' => now()->toDateString(),
            'is_direct_purchase' => '1',
            'project_id' => $project->id,
            'remarks' => 'Direct drop-off to site',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 12, 'unit_cost' => 6400],
            ],
        ])->assertRedirect(route('receive-stock.index'))->assertSessionHas('success');

        $this->assertSame($stockBefore, $panel->fresh()->current_stock);

        $dr = DeliveryReceipt::query()->where('is_direct_purchase', true)->firstOrFail();
        $this->assertMatchesRegularExpression('/^DR-\d{4}-\d{4}$/', $dr->dr_number);
        $this->assertSame($project->id, $dr->project_id);

        $this->assertDatabaseHas('stock_transactions', [
            'item_id' => $panel->id,
            'type' => StockTransaction::TYPE_RECEIVE,
            'quantity' => '12.00',
            'reference' => 'DR-DIRECT-100',
        ]);
        $this->assertDatabaseHas('stock_transactions', [
            'item_id' => $panel->id,
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => '12.00',
            'delivery_receipt_id' => $dr->id,
        ]);
    }

    public function test_issue_requires_draft_review_and_admin_approval_with_partial_release_and_unique_sequential_dr_numbers(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand

        // Reserve 10 units manually to confirm available_stock check blocks exceeding (64 - 10 = 54)
        $panel->reserved_stock = 10;
        $panel->save();

        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 55],
            ],
        ])->assertSessionHasErrors('lines.0.quantity');

        // Prepare approved Material Request reserving those 10 units
        $mr = MaterialRequest::query()->create([
            'request_number' => 'MR-2026-0001',
            'project_id' => $project->id,
            'requested_by' => $crewLead->id,
            'approved_by' => $admin->id,
            'crew_lead_id' => $crewLead->id,
            'status' => MaterialRequest::STATUS_APPROVED,
            'needed_date' => now()->addDays(2)->toDateString(),
            'approved_at' => now(),
        ]);
        $mrItem = $mr->items()->create([
            'item_id' => $panel->id,
            'quantity_requested' => 10,
            'quantity_reserved' => 10,
            'quantity_issued' => 0,
        ]);

        // Step 1: Staff drafts partial release of 6 out of 10 -> NO stock change, NO DR created
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'material_request_id' => $mr->id,
            'released_date' => now()->toDateString(),
            'notes' => 'Batch 1',
            'lines' => [
                ['item_id' => $panel->id, 'material_request_item_id' => $mrItem->id, 'quantity' => 6],
            ],
        ])->assertRedirect(route('issue-release.index'))->assertSessionHas('success');

        $draft1 = IssueDraft::query()->latest('id')->firstOrFail();
        $this->assertSame(IssueDraft::STATUS_PENDING_APPROVAL, $draft1->status);
        $this->assertSame($staff->id, $draft1->created_by);
        $this->assertNull($draft1->delivery_receipt_id);
        $this->assertSame(0, DeliveryReceipt::query()->count());
        $this->assertSame('64.00', $panel->fresh()->current_stock);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);
        $this->assertSame(MaterialRequest::STATUS_APPROVED, $mr->fresh()->status);

        // Non-admin cannot approve or reject pending issue drafts
        $this->actingAs($staff)->post(route('issue-release.pending.approve', $draft1))->assertStatus(403);
        $this->actingAs($staff)->post(route('issue-release.pending.reject', $draft1), ['rejection_reason' => 'No'])->assertStatus(403);

        // Admin approves draft1 -> creates DR #1, deducts stock, adjusts reservation
        $approveRes1 = $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft1));
        $dr1 = DeliveryReceipt::query()->latest('id')->firstOrFail();
        $approveRes1->assertRedirect(route('issue-release.show', $dr1));

        $this->assertSame(IssueDraft::STATUS_APPROVED, $draft1->fresh()->status);
        $this->assertSame($admin->id, $draft1->fresh()->approved_by);
        $this->assertSame($dr1->id, $draft1->fresh()->delivery_receipt_id);
        $this->assertSame(MaterialRequest::STATUS_PARTIALLY_ISSUED, $mr->fresh()->status);
        $this->assertSame('6.00', $mrItem->fresh()->quantity_issued);
        $this->assertSame('58.00', $panel->fresh()->current_stock);
        $this->assertSame('4.00', $panel->fresh()->reserved_stock);

        // Draft remaining 4 and approve -> generates second unique sequential DR number & marks MR issued
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'material_request_id' => $mr->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'material_request_item_id' => $mrItem->id, 'quantity' => 4],
            ],
        ])->assertRedirect(route('issue-release.index'));

        $draft2 = IssueDraft::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft2))
            ->assertSessionHas('success');

        $dr2 = DeliveryReceipt::query()->latest('id')->firstOrFail();
        $year = now()->format('Y');
        $this->assertSame("DR-{$year}-0001", $dr1->dr_number);
        $this->assertSame("DR-{$year}-0002", $dr2->dr_number);
        $this->assertSame(MaterialRequest::STATUS_ISSUED, $mr->fresh()->status);
        $this->assertSame('54.00', $panel->fresh()->current_stock);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);
    }

    public function test_issue_reject_cancel_and_approval_stock_recheck_leave_stock_and_dr_numbering_untouched(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $staffRole = Role::query()->where('slug', Role::SLUG_STAFF)->firstOrFail();
        $staff2 = User::factory()->create(['role_id' => $staffRole->id]);
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail(); // 12 on hand

        // Staff1 creates a manual draft for 5 units
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ])->assertRedirect(route('issue-release.index'));
        $draft1 = IssueDraft::query()->latest('id')->firstOrFail();

        // Reject requires reason
        $this->actingAs($admin)
            ->post(route('issue-release.pending.reject', $draft1), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        // Reject leaves stock & DR count at 0
        $this->actingAs($admin)
            ->post(route('issue-release.pending.reject', $draft1), ['rejection_reason' => 'Wrong project selected'])
            ->assertRedirect(route('issue-release.index'))
            ->assertSessionHas('success');

        $this->assertSame(IssueDraft::STATUS_REJECTED, $draft1->fresh()->status);
        $this->assertSame('Wrong project selected', $draft1->fresh()->rejection_reason);
        $this->assertSame('12.00', $panel->fresh()->current_stock);
        $this->assertSame(0, DeliveryReceipt::query()->count());

        // Staff1 creates a second draft for 5 units -> Staff2 cannot cancel Staff1's draft (403)
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ]);
        $draft2 = IssueDraft::query()->latest('id')->firstOrFail();

        $this->actingAs($staff2)->post(route('issue-release.pending.cancel', $draft2))->assertStatus(403);

        // Staff1 (creator) can cancel own draft -> no stock or DR change
        $this->actingAs($staff)->post(route('issue-release.pending.cancel', $draft2))
            ->assertRedirect(route('issue-release.index'))
            ->assertSessionHas('success');
        $this->assertSame(IssueDraft::STATUS_CANCELLED, $draft2->fresh()->status);
        $this->assertSame(0, DeliveryReceipt::query()->count());

        // Stock re-check at approval time: draft 10 units while 12 are available, then reduce stock via transaction
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
            ],
        ]);
        $draft3 = IssueDraft::query()->latest('id')->firstOrFail();

        // Another approved issue removes 6 units -> only 6 remain on hand, so draft3 (10 units) must fail approval
        $this->actingAs($admin)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 6],
            ],
        ]);
        $draft4 = IssueDraft::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft4))->assertSessionHas('success');
        $this->assertSame('6.00', $panel->fresh()->current_stock);

        // Approval of draft3 fails cleanly and consumes NO DR number (only DR-YYYY-0001 exists)
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft3))
            ->assertRedirect(route('issue-release.index'))
            ->assertSessionHas('error');

        $this->assertSame(IssueDraft::STATUS_PENDING_APPROVAL, $draft3->fresh()->status);
        $this->assertSame('6.00', $panel->fresh()->current_stock);
        $this->assertSame(1, DeliveryReceipt::query()->count());
        $year = now()->format('Y');
        $this->assertSame("DR-{$year}-0001", DeliveryReceipt::query()->firstOrFail()->dr_number);
    }

    public function test_void_delivery_receipt_is_admin_only_requires_reason_restores_stock_and_blocks_double_void(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand

        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ]);
        $draft = IssueDraft::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft))->assertSessionHas('success');

        $dr = DeliveryReceipt::query()->latest('id')->firstOrFail();
        $this->assertSame('59.00', $panel->fresh()->current_stock);

        // Staff gets 403 on void
        $this->actingAs($staff)
            ->post(route('issue-release.void', $dr), ['void_reason' => 'Wrong site'])
            ->assertStatus(403);

        // Admin must provide reason
        $this->actingAs($admin)
            ->post(route('issue-release.void', $dr), ['void_reason' => ''])
            ->assertSessionHasErrors('void_reason');

        // Admin void succeeds and restores stock
        $this->actingAs($admin)
            ->post(route('issue-release.void', $dr), ['void_reason' => 'Cancelled dispatch'])
            ->assertSessionHas('success');

        $this->assertSame(DeliveryReceipt::STATUS_VOIDED, $dr->fresh()->status);
        $this->assertSame('64.00', $panel->fresh()->current_stock);

        // Double void blocked
        $this->actingAs($admin)
            ->post(route('issue-release.void', $dr), ['void_reason' => 'Second attempt'])
            ->assertSessionHas('error');
        $this->assertSame('64.00', $panel->fresh()->current_stock);
    }

    public function test_crew_lead_gets_403_on_receive_stock_and_issue_release(): void
    {
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();

        $this->actingAs($crewLead)->get(route('receive-stock.index'))->assertStatus(403);
        $this->actingAs($crewLead)->post(route('receive-stock.delivery.store'), [])->assertStatus(403);
        $this->actingAs($crewLead)->post(route('receive-stock.opening.store'), [])->assertStatus(403);
        $this->actingAs($crewLead)->get(route('issue-release.index'))->assertStatus(403);
        $this->actingAs($crewLead)->post(route('issue-release.store'), [])->assertStatus(403);
    }

    public function test_admin_can_backdate_issue_after_earliest_receipt_through_review_and_approve_while_staff_cannot_and_future_is_blocked(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        // Record an older historical receipt (10 days ago)
        $tenDaysAgo = now()->subDays(10)->toDateString();
        $this->actingAs($admin)->post(route('receive-stock.delivery.store'), [
            'supplier_id' => $supplier->id,
            'dr_number' => 'DR-HIST-01',
            'received_date' => $tenDaysAgo,
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
            ],
        ])->assertRedirect(route('receive-stock.index'));

        // Future release date blocked for Admin
        $this->actingAs($admin)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('released_date');

        // Staff cannot backdate before today
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->subDays(2)->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('released_date');

        // Admin cannot backdate before earliest receipt date (10 days ago)
        $this->actingAs($admin)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => now()->subDays(12)->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('released_date');

        // Admin can backdate to 5 days ago -> saves as pending_approval draft first (NO stock change yet)
        $fiveDaysAgo = now()->subDays(5)->toDateString();
        $stockBefore = $panel->fresh()->current_stock;
        $saveRes = $this->actingAs($admin)->post(route('issue-release.store'), [
            'project_id' => $project->id,
            'released_date' => $fiveDaysAgo,
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 3],
            ],
        ]);
        $draft = IssueDraft::query()->latest('id')->firstOrFail();
        $saveRes->assertRedirect(route('issue-release.index', ['review_issue' => $draft->id]));

        $this->assertSame(IssueDraft::STATUS_PENDING_APPROVAL, $draft->status);
        $this->assertSame(0, DeliveryReceipt::query()->count());
        $this->assertSame($stockBefore, $panel->fresh()->current_stock);

        // Explicit approval issues the DR with the backdated release/transaction date
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $draft))
            ->assertSessionHas('success');

        $dr = DeliveryReceipt::query()->latest('id')->firstOrFail();
        $this->assertSame($fiveDaysAgo, $dr->released_date->toDateString());
        $this->assertSame(
            $fiveDaysAgo,
            $dr->stockTransactions()->firstOrFail()->transaction_date->toDateString()
        );
    }
}
