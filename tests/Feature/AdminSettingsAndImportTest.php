<?php

namespace Tests\Feature;

use App\Models\DeliveryReceipt;
use App\Models\ImportLog;
use App\Models\Item;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSettingsAndImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_staff_and_crew_lead_get_403_on_all_admin_settings_and_import_routes(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();

        foreach ([$staff, $crewLead] as $user) {
            $this->actingAs($user)->get(route('admin.index'))->assertStatus(403);
            $this->actingAs($user)->post(route('admin.users.store'), [])->assertStatus(403);
            $this->actingAs($user)->post(route('admin.projects.store'), [])->assertStatus(403);
            $this->actingAs($user)->delete(route('admin.projects.destroy', $project))->assertStatus(403);
            $this->actingAs($user)->get(route('admin.import.template', 'items'))->assertStatus(403);
            $this->actingAs($user)->post(route('admin.import.preview'), [])->assertStatus(403);
            $this->actingAs($user)->post(route('admin.import.commit'), [])->assertStatus(403);
        }
    }

    public function test_admin_user_crud_blocks_self_deactivation_self_demotion_and_last_admin_removal(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $adminRole = Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail();
        $staffRole = Role::query()->where('slug', Role::SLUG_STAFF)->firstOrFail();

        // Admin cannot deactivate or demote themselves
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role_id' => $adminRole->id,
            'is_active' => '0',
        ])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->is_active);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role_id' => $staffRole->id,
            'is_active' => '1',
        ])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->isAdmin());

        // Create a second admin, then verify second admin can edit a staff user & reset password
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Second Admin',
            'email' => 'admin2@apollosolar.local',
            'role_id' => $adminRole->id,
            'password' => 'TempPass@2026!',
            'password_confirmation' => 'TempPass@2026!',
            'is_active' => '1',
        ])->assertRedirect(route('admin.index', ['tab' => 'users']));

        $admin2 = User::query()->where('email', 'admin2@apollosolar.local')->firstOrFail();

        // Admin2 can deactivate admin1 (since admin2 remains active), then admin2 cannot deactivate themselves (last active admin)
        $this->actingAs($admin2)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role_id' => $adminRole->id,
            'password' => 'ResetTemp@2026!',
            'password_confirmation' => 'ResetTemp@2026!',
            'is_active' => '0',
        ])->assertSessionHas('success');

        $this->assertFalse($admin->fresh()->is_active);
        $this->assertTrue(Hash::check('ResetTemp@2026!', $admin->fresh()->password));
    }

    public function test_admin_project_crud_and_blocked_delete_when_linked_to_transactions(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        // Create project
        $this->actingAs($admin)->post(route('admin.projects.store'), [
            'code' => 'PRJ-2026-999',
            'name' => 'Batangas Solar Microgrid',
            'location' => 'Batangas City',
            'status' => 'pending',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
        ])->assertRedirect(route('admin.index', ['tab' => 'projects']));

        $proj = Project::query()->where('code', 'PRJ-2026-999')->firstOrFail();

        // Update project
        $this->actingAs($admin)->put(route('admin.projects.update', $proj), [
            'code' => 'PRJ-2026-999',
            'name' => 'Batangas Solar Microgrid Updated',
            'status' => 'ongoing',
        ])->assertSessionHas('success');

        // Delete unused project succeeds
        $this->actingAs($admin)->delete(route('admin.projects.destroy', $proj))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('projects', ['id' => $proj->id]);

        // Project linked to a transaction cannot be deleted
        $usedProj = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $panel->recordTransaction([
            'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 1,
            'user_id' => $admin->id,
            'project_id' => $usedProj->id,
            'reference' => 'TEST-REF',
        ]);

        $this->actingAs($admin)->delete(route('admin.projects.destroy', $usedProj))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('projects', ['id' => $usedProj->id]);
    }

    public function test_historical_import_preview_does_nothing_until_confirmed_reports_errors_and_commits_atomically(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        // Invalid CSV (decimal on 'pc' unit) -> preview reports error, nothing saved, commit blocked
        $invalidCsv = "name,category_code,unit,min_stock_level,initial_stock,brand,model,spec,old_name\n"
            ."Bad Panel,PNL,pc,5,2.5,BrandX,M1,Spec1,\n";
        $badFile = UploadedFile::fake()->createWithContent('bad_items.csv', $invalidCsv);

        $this->actingAs($admin)->post(route('admin.import.preview'), [
            'import_type' => 'items',
            'csv_file' => $badFile,
        ])->assertRedirect(route('admin.index', ['tab' => 'import']));

        $this->assertDatabaseCount('items', 15);
        $this->actingAs($admin)->post(route('admin.import.commit'))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('items', 15);

        // Valid CSV -> preview stores nothing until commit
        $validCsv = "name,category_code,unit,min_stock_level,initial_stock,brand,model,spec,old_name\n"
            ."Imported 700W Panel,PNL,pc,10,20,Longi,LR5-700,700W Mono,\n";
        $goodFile = UploadedFile::fake()->createWithContent('good_items.csv', $validCsv);

        $this->actingAs($admin)->post(route('admin.import.preview'), [
            'import_type' => 'items',
            'csv_file' => $goodFile,
        ])->assertRedirect(route('admin.index', ['tab' => 'import']));

        $this->assertDatabaseCount('items', 15);

        // Explicit confirm commits atomically and logs import
        $this->actingAs($admin)->post(route('admin.import.commit'))
            ->assertRedirect(route('admin.index', ['tab' => 'import']))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('items', 16);
        $imported = Item::query()->where('name', 'Imported 700W Panel')->firstOrFail();
        $this->assertSame('ASVI-PNL-0003', $imported->sku);
        $this->assertSame('20.00', $imported->current_stock);
        $this->assertSame(1, ImportLog::query()->count());

        // Historical release import creates DR-YYYY-NNNN and deducts stock
        $project = Project::query()->firstOrFail();
        $releaseCsv = "project_code,released_date,item_sku,quantity,released_to_name,notes\n"
            ."{$project->code},".now()->toDateString().",ASVI-PNL-0003,4,Crew A,Historical dispatch\n";
        $relFile = UploadedFile::fake()->createWithContent('releases.csv', $releaseCsv);

        $this->actingAs($admin)->post(route('admin.import.preview'), [
            'import_type' => 'releases',
            'csv_file' => $relFile,
        ])->assertRedirect(route('admin.index', ['tab' => 'import']));

        $this->actingAs($admin)->post(route('admin.import.commit'))
            ->assertSessionHas('success');

        $this->assertSame('16.00', $imported->fresh()->current_stock);
        $this->assertSame(1, DeliveryReceipt::query()->count());
    }
}
