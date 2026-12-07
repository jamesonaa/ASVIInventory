<?php

namespace Tests\Feature;

use App\Models\DeliveryReceipt;
use App\Models\IssueDraft;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockCorrectionRequest;
use App\Models\StockTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialRequestAndReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_crew_lead_can_create_shortage_request_and_admin_approve_reserves_up_to_available(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand
        $shortPanel = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail(); // 12 on hand

        // Request exceeding available stock (shortage) is allowed
        $response = $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDays(2)->toDateString(),
            'crew_lead_id' => $crewLead->id,
            'notes' => 'Phase 1 array',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
                ['item_id' => $shortPanel->id, 'quantity' => 20], // Short by 8
            ],
        ]);

        $mr = MaterialRequest::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('material-requests.show', $mr));
        $this->assertMatchesRegularExpression('/^MR-\d{8}-[A-Z0-9]{6}$/', $mr->request_number);
        $this->assertSame(MaterialRequest::STATUS_PENDING, $mr->status);

        $this->actingAs($crewLead)->get(route('material-requests.show', $mr))
            ->assertStatus(200)
            ->assertSee('Short');

        // Admin approves -> reserves 10 of panel and 12 (up to available) of shortPanel
        $this->actingAs($admin)->post(route('material-requests.approve', $mr))
            ->assertRedirect(route('material-requests.show', $mr));

        $this->assertSame(MaterialRequest::STATUS_APPROVED, $mr->fresh()->status);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);
        $this->assertSame('12.00', $shortPanel->fresh()->reserved_stock);

        // Ready to release queue in Issue/Release shows approved request, and releasing goes through draft -> Admin approve
        $this->actingAs($staff)->get(route('issue-release.index'))
            ->assertStatus(200)
            ->assertSee($mr->request_number);

        $mrItem1 = $mr->items()->where('item_id', $panel->id)->firstOrFail();
        $this->actingAs($staff)->post(route('issue-release.store'), [
            'material_request_id' => $mr->id,
            'released_date' => now()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'material_request_item_id' => $mrItem1->id, 'quantity' => 10],
            ],
        ])->assertRedirect(route('issue-release.index'));

        // Still untouched until Admin approves the issue draft
        $this->assertSame('64.00', $panel->fresh()->current_stock);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);

        $issueDraft = IssueDraft::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('issue-release.pending.approve', $issueDraft))
            ->assertRedirect();

        $this->assertSame('54.00', $panel->fresh()->current_stock);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);
        $this->assertSame('0.00', $mrItem1->fresh()->quantity_reserved);
        $this->assertSame(MaterialRequest::STATUS_PARTIALLY_ISSUED, $mr->fresh()->status);
    }

    public function test_reject_requires_reason_and_releases_reservation_and_cancel_releases_reservation(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 15],
            ],
        ]);
        $mr1 = MaterialRequest::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('material-requests.approve', $mr1));
        $this->assertSame('15.00', $panel->fresh()->reserved_stock);

        // Reject requires reason
        $this->actingAs($admin)
            ->post(route('material-requests.reject', $mr1), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        // Reject releases reservation
        $this->actingAs($admin)
            ->post(route('material-requests.reject', $mr1), ['rejection_reason' => 'Project rescheduled'])
            ->assertRedirect(route('material-requests.show', $mr1));

        $this->assertSame(MaterialRequest::STATUS_REJECTED, $mr1->fresh()->status);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);

        // Pending cancel by requester
        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 8],
            ],
        ]);
        $mr2 = MaterialRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($crewLead)->post(route('material-requests.cancel', $mr2))
            ->assertRedirect(route('material-requests.show', $mr2));
        $this->assertSame(MaterialRequest::STATUS_CANCELLED, $mr2->fresh()->status);
    }

    public function test_crew_lead_scoping_and_staff_read_only_on_material_requests(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead1 = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $crewLeadRole = Role::query()->where('slug', Role::SLUG_CREW_LEAD)->firstOrFail();
        $crewLead2 = User::factory()->create(['role_id' => $crewLeadRole->id]);
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($crewLead1)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ]);
        $mr1 = MaterialRequest::query()->latest('id')->firstOrFail();

        // Another Crew Lead cannot see mr1 in list or view it (403)
        $crew2Index = $this->actingAs($crewLead2)->get(route('material-requests.index'));
        $crew2Index->assertStatus(200);
        $this->assertFalse($crew2Index->viewData('requests')->contains('id', $mr1->id));
        $this->actingAs($crewLead2)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertDontSee($mr1->request_number);
        $this->actingAs($crewLead2)->get(route('material-requests.show', $mr1))
            ->assertStatus(403);

        // Staff can view index and show read-only, gets 403 on create/approve/reject/cancel
        $this->actingAs($staff)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertSee($mr1->request_number)
            ->assertDontSee('Review &amp; Submit', false);
        $this->actingAs($staff)->get(route('material-requests.show', $mr1))->assertStatus(200);
        $this->actingAs($staff)->post(route('material-requests.store'), [])->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.approve', $mr1))->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.reject', $mr1), ['rejection_reason' => 'No'])->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.cancel', $mr1))->assertStatus(403);

        // Admin can see all
        $this->actingAs($admin)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertSee($mr1->request_number);
    }

    public function test_site_returns_unused_to_stock_and_defective_to_quarantine_only(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand, 0 quarantine

        // Unused return adds to current_stock
        $this->actingAs($staff)->post(route('return-adjustment.return.store'), [
            'project_id' => $project->id,
            'returned_date' => now()->toDateString(),
            'condition' => 'unused',
            'remarks' => 'Leftover modules',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 3],
            ],
        ])->assertRedirect(route('return-adjustment.index'))->assertSessionHas('success');

        $panel->refresh();
        $this->assertSame('67.00', $panel->current_stock);
        $this->assertSame('0.00', $panel->quarantine_stock);

        // Defective return adds to quarantine_stock only
        $this->actingAs($staff)->post(route('return-adjustment.return.store'), [
            'project_id' => $project->id,
            'returned_date' => now()->toDateString(),
            'condition' => 'defective',
            'remarks' => 'Cracked glass on site',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('return-adjustment.index'))->assertSessionHas('success');

        $panel->refresh();
        $this->assertSame('67.00', $panel->current_stock);
        $this->assertSame('2.00', $panel->quarantine_stock);
    }

    public function test_stock_correction_approval_reject_negative_block_and_crew_lead_403(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail(); // 12 on hand

        // Crew Lead gets 403 on returns & adjustments
        $this->actingAs($crewLead)->get(route('return-adjustment.index'))->assertStatus(403);
        $this->actingAs($crewLead)->post(route('return-adjustment.return.store'), [])->assertStatus(403);
        $this->actingAs($crewLead)->post(route('return-adjustment.correction.store'), [])->assertStatus(403);

        // Negative stock removal blocked on submission
        $this->actingAs($staff)->post(route('return-adjustment.correction.store'), [
            'item_id' => $panel->id,
            'direction' => 'remove',
            'quantity' => 99,
            'reason' => 'Damaged in warehouse',
            'notes' => 'Too many removed',
        ])->assertSessionHasErrors('quantity');

        // Valid correction submitted -> stock NOT changed until Admin approves
        $this->actingAs($staff)->post(route('return-adjustment.correction.store'), [
            'item_id' => $panel->id,
            'direction' => 'remove',
            'quantity' => 2,
            'reason' => 'Damaged in warehouse',
            'notes' => '2 panels cracked in rack',
        ])->assertRedirect(route('return-adjustment.index'));

        $corr1 = StockCorrectionRequest::query()->latest('id')->firstOrFail();
        $this->assertSame('12.00', $panel->fresh()->current_stock);
        $this->assertSame(StockCorrectionRequest::STATUS_PENDING, $corr1->status);

        // Staff cannot approve
        $this->actingAs($staff)->post(route('return-adjustment.correction.approve', $corr1))->assertStatus(403);

        // Admin approves -> stock updates via adjustment transaction
        $this->actingAs($admin)->post(route('return-adjustment.correction.approve', $corr1))
            ->assertRedirect(route('return-adjustment.index'))
            ->assertSessionHas('success');

        $this->assertSame('10.00', $panel->fresh()->current_stock);
        $this->assertSame(StockCorrectionRequest::STATUS_APPROVED, $corr1->fresh()->status);

        // Reject needs note
        $this->actingAs($staff)->post(route('return-adjustment.correction.store'), [
            'item_id' => $panel->id,
            'direction' => 'add',
            'quantity' => 5,
            'reason' => 'Found unrecorded stock',
            'notes' => 'Found behind pallet',
        ]);
        $corr2 = StockCorrectionRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)->post(route('return-adjustment.correction.reject', $corr2), [
            'review_notes' => '',
        ])->assertSessionHasErrors('review_notes');

        $this->actingAs($admin)->post(route('return-adjustment.correction.reject', $corr2), [
            'review_notes' => 'Belongs to another project',
        ])->assertSessionHas('success');

        $this->assertSame(StockCorrectionRequest::STATUS_REJECTED, $corr2->fresh()->status);
        $this->assertSame('10.00', $panel->fresh()->current_stock);
    }

    public function test_admin_material_request_no_longer_auto_approves_and_allows_past_needed_date_while_crew_lead_cannot_backdate(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        // Crew Lead cannot use past needed_date
        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->subDays(3)->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ])->assertSessionHasErrors('needed_date');

        // Admin can use past needed_date, but request starts Pending and does NOT reserve stock until explicit approval
        $pastDate = now()->subDays(3)->toDateString();
        $this->actingAs($admin)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => $pastDate,
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
            ],
        ])->assertRedirect();

        $mr = MaterialRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(MaterialRequest::STATUS_PENDING, $mr->status);
        $this->assertFalse((bool) $mr->auto_approved);
        $this->assertSame($admin->id, $mr->requested_by);
        $this->assertNull($mr->approved_by);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);

        // Explicit Admin approval reserves stock
        $this->actingAs($admin)->post(route('material-requests.approve', $mr))
            ->assertRedirect(route('material-requests.show', $mr));

        $this->assertSame(MaterialRequest::STATUS_APPROVED, $mr->fresh()->status);
        $this->assertSame($admin->id, $mr->fresh()->approved_by);
        $this->assertFalse((bool) $mr->fresh()->auto_approved);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);
    }
}
