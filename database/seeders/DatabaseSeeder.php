<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            RolesAndPermissionsSeeder::class,
            SnapshotMasterAndEmployeeSeeder::class,
            SppdRateStandardSeeder::class,
            SimulationSeeder::class,
        ]);

        \App\Models\OvertimeSetting::firstOrCreate([], [
            'allowed_creator_roles' => ['HR'],
        ]);
    }
}
