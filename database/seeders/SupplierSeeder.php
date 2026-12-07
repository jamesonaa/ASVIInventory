<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        // SAMPLE DATA: Demo suppliers for Apollo Solar Ventures Inc.
        $suppliers = [
            [
                'name' => 'Helios Solar Distribution Inc. (Sample)',
                'contact_person' => 'Marco Villanueva',
                'phone' => '+63 2 8555 0142',
                'email' => 'orders@heliossolar.example.com',
                'address' => 'Laguna Technopark, Biñan, Laguna',
                'notes' => 'Sample supplier for PV modules and hybrid inverters.',
                'is_active' => true,
            ],
            [
                'name' => 'Pacific Grid Components Corp. (Sample)',
                'contact_person' => 'Elena Reyes',
                'phone' => '+63 2 8555 0198',
                'email' => 'sales@pacificgrid.example.com',
                'address' => 'Ortigas Center, Pasig City',
                'notes' => 'Sample supplier for DC/AC breakers, SPDs, and combiner boxes.',
                'is_active' => true,
            ],
            [
                'name' => 'SunRail Aluminum Systems (Sample)',
                'contact_person' => 'Dante Mendoza',
                'phone' => '+63 46 555 0117',
                'email' => 'supply@sunrail.example.com',
                'address' => 'Carmona Industrial Estate, Cavite',
                'notes' => 'Sample supplier for mounting rails, clamps, and roof brackets.',
                'is_active' => true,
            ],
            [
                'name' => 'VoltLine Wire & Conduit Co. (Sample)',
                'contact_person' => 'Clarissa Lim',
                'phone' => '+63 2 8555 0175',
                'email' => 'dispatch@voltline.example.com',
                'address' => 'Valenzuela Industrial Zone, Metro Manila',
                'notes' => 'Sample supplier for PV solar cables and MC4 accessories.',
                'is_active' => true,
            ],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::query()->updateOrCreate(
                ['name' => $supplier['name']],
                $supplier
            );
        }
    }
}
