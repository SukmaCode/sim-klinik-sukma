<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InitialClinicSeeder::class,
            RbacSeeder::class,
            ClinicMasterSeeder::class,
            LabMasterSeeder::class,
        ]);

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call([
            UserAndStaffSeeder::class,
            PharmacyMasterSeeder::class,
            PharmacyInventorySeeder::class,
            PatientSeeder::class,
            OutpatientDemoSeeder::class,
        ]);
    }
}
