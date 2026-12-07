<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::query()->pluck('id', 'slug');

        // Default Admin account (change password immediately after first login).
        User::query()->updateOrCreate(
            ['email' => 'admin@apollosolar.local'],
            [
                'role_id' => $roles[Role::SLUG_ADMIN],
                'name' => 'ASVI System Admin',
                'password' => Hash::make('Admin@ASVI2026!'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // SAMPLE DATA: Demo Staff and Crew Lead accounts for role-based testing.
        User::query()->updateOrCreate(
            ['email' => 'staff@apollosolar.local'],
            [
                'role_id' => $roles[Role::SLUG_STAFF],
                'name' => 'Sample Warehouse Staff',
                'password' => Hash::make('Staff@ASVI2026!'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'crewlead@apollosolar.local'],
            [
                'role_id' => $roles[Role::SLUG_CREW_LEAD],
                'name' => 'Sample Crew Lead',
                'password' => Hash::make('Crew@ASVI2026!'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );
    }
}
