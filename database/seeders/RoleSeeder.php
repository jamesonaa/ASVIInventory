<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'slug' => Role::SLUG_ADMIN,
                'name' => 'Admin',
                'description' => 'Full access to all inventory modules, user/role management, and system settings.',
            ],
            [
                'slug' => Role::SLUG_STAFF,
                'name' => 'Staff',
                'description' => 'Store personnel managing item catalog, stock receipts, issues, returns, adjustments, and physical counts.',
            ],
            [
                'slug' => Role::SLUG_WAREHOUSE,
                'name' => 'Warehouse Staff',
                'description' => 'Warehouse personnel: own dashboard (Incoming, Count, Outgoing) and receiving deliveries against Purchase Orders.',
            ],
            [
                'slug' => Role::SLUG_CREW_LEAD,
                'name' => 'Crew Lead',
                'description' => 'Field installation leads who view the catalog and submit/track site material requests.',
            ],
            [
                'slug' => Role::SLUG_PROJECT_OWNER,
                'name' => 'Project Owner',
                'description' => 'Sales: creates job orders from the approved BOQ and hands them to the secretary. Sees own job orders, clients and the calendar.',
            ],
            [
                'slug' => Role::SLUG_SECRETARY,
                'name' => 'Secretary',
                'description' => 'Receives and books job orders, keeps client profiles, sends RFQs to suppliers and prepares Purchase Orders.',
            ],
            [
                'slug' => Role::SLUG_TECHNICAL,
                'name' => 'Technical',
                'description' => 'Technical team: views job orders and their materials, client details and the calendar. No supplier prices.',
            ],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(
                ['slug' => $role['slug']],
                ['name' => $role['name'], 'description' => $role['description']]
            );
        }
    }
}
