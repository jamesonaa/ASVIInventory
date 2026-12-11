<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Project;
use App\Models\SheetSyncRun;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerParser;
use App\Services\Ledger\LedgerSyncService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, UserSeeder::class]);
        $this->staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        // Use the fixture's Issued rows as real (non-sample) issues. The Valenzuela row carries an
        // app delivery number, as a dispatch from the Deliver screen writes it to the sheet.
        $tabs = (new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt')))->fetch();
        $header = $tabs['Issued'][0];
        $remarks = array_search('Remarks', $header, true);
        $ref = array_search('MRS / Ref No.', $header, true);
        foreach (array_keys($tabs['Issued']) as $i) {
            if ($i === 0) {
                continue;
            }
            $tabs['Issued'][$i][$remarks] = 'Row '.$i;
            if (($tabs['Issued'][$i][array_search('Project', $header, true)] ?? '') === 'Valenzuela') {
                $tabs['Issued'][$i][$ref] = 'DLV-2026-0042';
            }
        }
        app(LedgerSyncService::class)->sync((new LedgerParser)->parse($tabs), SheetSyncRun::TRIGGER_CLI);

        $client = Client::create(['name' => 'Valenzuela', 'created_by' => $this->staff->id]);
        Delivery::create([
            'delivery_no' => 'DLV-2026-0042', 'client_id' => $client->id, 'status' => Delivery::STATUS_DISPATCHED,
            'batch_key' => 'test', 'created_by' => $this->staff->id,
        ]);
    }

    private function project(string $name): Project
    {
        return Project::query()->where('name', $name)->firstOrFail();
    }

    public function test_list_shows_every_project_with_its_totals(): void
    {
        $this->actingAs($this->staff)
            ->get(route('project-materials.index'))
            ->assertOk()
            ->assertSee('Project Materials')
            // Marawoy: 3 lines, 3 different items, 24 + 120 + 30 = 174 issued, all on Dec 5
            ->assertSeeInOrder(['Marawoy', '3', '3', '174', 'Dec 5, 2026', 'Dec 5, 2026'])
            ->assertSee('STALLION');
    }

    public function test_list_search_filters_projects(): void
    {
        $this->actingAs($this->staff)
            ->get(route('project-materials.index', ['q' => 'stall']))
            ->assertOk()
            ->assertSee('STALLION')
            ->assertDontSee('Marawoy');
    }

    public function test_project_page_lists_issues_and_totals_per_item(): void
    {
        $this->actingAs($this->staff)
            ->get(route('project-materials.show', $this->project('STALLION')))
            ->assertOk()
            ->assertSee('Total per item')
            ->assertSee('ASVI-001')
            ->assertSee('ASVI-380')
            ->assertSee('MRS-0001')
            ->assertSee('Site engineer')
            ->assertSee('150')
            ->assertDontSee('ASVI-019'); // issued to Gen. Trias, not STALLION
    }

    public function test_item_search_and_date_range_filter_the_project_page(): void
    {
        $marawoy = $this->project('Marawoy');

        $this->actingAs($this->staff)
            ->get(route('project-materials.show', ['project' => $marawoy, 'q' => 'MC4']))
            ->assertOk()
            ->assertSee('ASVI-439')
            ->assertDontSee('ASVI-380');

        $this->actingAs($this->staff)
            ->get(route('project-materials.show', ['project' => $marawoy, 'from' => '2026-12-06']))
            ->assertOk()
            ->assertSee('Nothing matches these filters');
    }

    public function test_app_delivery_numbers_are_tagged_and_not_counted_twice(): void
    {
        $valenzuela = $this->project('Valenzuela');

        $this->assertSame(1, StockTransaction::query()->where('project_id', $valenzuela->id)->where('type', 'issue')->count());

        $this->actingAs($this->staff)
            ->get(route('project-materials.show', $valenzuela))
            ->assertOk()
            ->assertSee('DLV-2026-0042')
            ->assertSee('Delivery made in the app');
    }

    public function test_export_csv_and_print_follow_the_filters(): void
    {
        $marawoy = $this->project('Marawoy');

        $csv = $this->actingAs($this->staff)
            ->get(route('project-materials.export', ['project' => $marawoy, 'q' => 'MC4']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('Date,"Item Code",Item,Quantity,Unit,Reference,"Issued To",Remarks', $csv);
        $this->assertStringContainsString('ASVI-439', $csv);
        $this->assertStringNotContainsString('ASVI-380', $csv);

        $this->actingAs($this->staff)
            ->get(route('project-materials.print', ['project' => $marawoy]))
            ->assertOk()
            ->assertSee('Project Materials: Marawoy')
            ->assertSee('Received by (site)')
            ->assertSee('ASVI-380');
    }

    public function test_same_roles_as_the_inventory_list_can_open_it(): void
    {
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $this->actingAs($crewLead)->get(route('project-materials.index'))->assertOk();

        auth()->logout();
        $this->get(route('project-materials.index'))->assertRedirect(route('login'));
    }

    public function test_home_and_sidebar_link_to_it(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index'))
            ->assertOk()
            ->assertSee(route('project-materials.index'), false);
    }
}
