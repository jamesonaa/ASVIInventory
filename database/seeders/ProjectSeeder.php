<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        // SAMPLE DATA: Demo solar installation projects across pending, ongoing, and finished statuses.
        $projects = [
            [
                'code' => 'PRJ-2026-001',
                'name' => 'Quezon City Commercial Rooftop (Sample)',
                'location' => 'Quezon City, Metro Manila',
                'status' => Project::STATUS_ONGOING,
                'start_date' => now()->startOfMonth()->addDays(1)->toDateString(),
                'end_date' => now()->startOfMonth()->addDays(18)->toDateString(),
                'description' => '50kWp commercial grid-tie rooftop installation.',
            ],
            [
                'code' => 'PRJ-2026-002',
                'name' => 'Valenzuela Warehouse PV Array (Sample)',
                'location' => 'Valenzuela City, Metro Manila',
                'status' => Project::STATUS_ONGOING,
                'start_date' => now()->startOfMonth()->addDays(4)->toDateString(),
                'end_date' => now()->startOfMonth()->addDays(24)->toDateString(),
                'description' => '80kWp industrial warehouse solar system.',
            ],
            [
                'code' => 'PRJ-2026-003',
                'name' => 'Laguna Cold Storage Hybrid (Sample)',
                'location' => 'Biñan, Laguna',
                'status' => Project::STATUS_PENDING,
                'start_date' => now()->startOfMonth()->addDays(15)->toDateString(),
                'end_date' => now()->startOfMonth()->addDays(28)->toDateString(),
                'description' => '30kWp hybrid solar + LiFePO4 battery backup.',
            ],
            [
                'code' => 'PRJ-2026-004',
                'name' => 'Cavite Residence 10kWp Hybrid (Sample)',
                'location' => 'Carmona, Cavite',
                'status' => Project::STATUS_PENDING,
                'start_date' => now()->startOfMonth()->addDays(20)->toDateString(),
                'end_date' => now()->addMonth()->startOfMonth()->addDays(4)->toDateString(),
                'description' => 'Residential rooftop solar and storage retrofit.',
            ],
            [
                'code' => 'PRJ-2026-005',
                'name' => 'Pasig Office Solar Retrofit (Sample)',
                'location' => 'Ortigas Center, Pasig City',
                'status' => Project::STATUS_FINISHED,
                'start_date' => now()->subMonth()->startOfMonth()->addDays(5)->toDateString(),
                'end_date' => now()->startOfMonth()->addDays(2)->toDateString(),
                'description' => 'Completed 20kWp office rooftop array.',
            ],
        ];

        foreach ($projects as $project) {
            Project::query()->updateOrCreate(
                ['code' => $project['code']],
                $project
            );
        }
    }
}
