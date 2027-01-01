<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InitialClinicSeeder::class,
            RbacSeeder::class,
            ClinicMasterSeeder::class,
        ]);

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $ownerRole = Role::query()
            ->where('clinic_id', $clinic->id)
            ->where('slug', 'owner')
            ->firstOrFail();

        $owner = User::query()->firstOrCreate(
            [
                'clinic_id' => $clinic->id,
                'username' => 'owner',
            ],
            [
                'name' => 'Owner Klinik',
                'email' => 'owner@klinik.local',
                'password' => Hash::make('password'),
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $owner->roles()->sync([
            $ownerRole->id => [
                'id' => (string) Str::uuid(),
                'clinic_id' => $clinic->id,
                'assigned_by' => $owner->id,
                'assigned_at' => now(),
            ],
        ]);

        $this->call(PharmacyMasterSeeder::class);
    }
}
