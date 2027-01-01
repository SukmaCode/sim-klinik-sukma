<?php

namespace App\Modules\Patient\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientAllergy;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Role $ownerRole;

    private Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);

        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->ownerRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'owner')->firstOrFail();
        $this->adminRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'administrasi')->firstOrFail();
    }

    public function test_patient_registration_encrypts_nik_and_generates_rm_number(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);
        $nik = '3201010101900001';

        $this->actingAs($admin)
            ->post('/patients', [
                'full_name' => 'Budi Santoso Uji',
                'nik' => $nik,
                'sex' => 'male',
                'date_of_birth' => '1990-01-01',
                'phone' => '081234567890',
            ])
            ->assertRedirect();

        $patient = Patient::query()->where('full_name', 'Budi Santoso Uji')->firstOrFail();
        $this->assertStringStartsWith('RM-'.now()->format('Ym').'-', $patient->patient_number);

        $identifier = DB::table('patient_identifiers')
            ->where('patient_id', $patient->id)
            ->where('identifier_type', 'nik')
            ->first();

        $this->assertNotNull($identifier);
        $this->assertNotSame($nik, $identifier->identifier_hash);
        $this->assertNotSame($nik, $identifier->identifier_value_encrypted);
        $this->assertSame($nik, Crypt::decryptString($identifier->identifier_value_encrypted));

        // Duplicate NIK must be rejected
        $this->actingAs($admin)
            ->post('/patients', [
                'full_name' => 'Duplikat NIK Uji',
                'nik' => $nik,
            ])
            ->assertSessionHasErrors('nik');
    }

    public function test_patient_without_nik_can_be_registered_and_completed_later(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);

        $this->actingAs($admin)
            ->post('/patients', [
                'full_name' => 'Bayi Darurat Uji',
                'sex' => 'unknown',
            ])
            ->assertRedirect();

        $patient = Patient::query()->where('full_name', 'Bayi Darurat Uji')->firstOrFail();
        $this->assertSame(0, DB::table('patient_identifiers')->where('patient_id', $patient->id)->count());

        $this->actingAs($admin)
            ->put("/patients/{$patient->id}", [
                'full_name' => 'Bayi Darurat Uji',
                'nik' => '3201010101260002',
                'sex' => 'female',
            ])
            ->assertRedirect("/patients/{$patient->id}");

        $this->assertSame(1, DB::table('patient_identifiers')->where('patient_id', $patient->id)->count());
    }

    public function test_duplicate_detection_allergies_and_controlled_merge(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);
        $owner = $this->createUserWithRole($this->ownerRole);

        $this->actingAs($admin)->post('/patients', [
            'full_name' => 'Pasien Utama Uji',
            'date_of_birth' => '1985-05-10',
        ]);
        $this->actingAs($admin)->post('/patients', [
            'full_name' => 'Pasien Duplikat Uji',
            'date_of_birth' => '1985-05-10',
        ]);

        $primary = Patient::query()->where('full_name', 'Pasien Utama Uji')->firstOrFail();
        $duplicate = Patient::query()->where('full_name', 'Pasien Duplikat Uji')->firstOrFail();

        $this->actingAs($admin)
            ->getJson('/patients/duplicates?full_name=Pasien+Utama&date_of_birth=1985-05-10')
            ->assertOk()
            ->assertJsonFragment(['patient_number' => $primary->patient_number]);

        $this->actingAs($admin)
            ->post("/patients/{$duplicate->id}/allergies", [
                'allergen' => 'Penisilin',
                'severity' => 'severe',
                'reaction' => 'Ruam kulit',
            ])
            ->assertRedirect("/patients/{$duplicate->id}");

        $allergy = PatientAllergy::query()->where('patient_id', $duplicate->id)->firstOrFail();
        $this->assertTrue($allergy->is_active);

        // Administrasi lacks patients.merge permission
        $this->actingAs($admin)
            ->post("/patients/{$duplicate->id}/merge", [
                'target_patient_id' => $primary->id,
                'reason' => 'Data ganda terverifikasi',
            ])
            ->assertStatus(403);

        // Owner can merge
        $this->actingAs($owner)
            ->post("/patients/{$duplicate->id}/merge", [
                'target_patient_id' => $primary->id,
                'reason' => 'Data ganda terverifikasi',
            ])
            ->assertRedirect("/patients/{$primary->id}");

        $this->assertDatabaseHas('patients', [
            'id' => $duplicate->id,
            'status' => 'merged',
            'merged_into_patient_id' => $primary->id,
        ]);
        $this->assertDatabaseHas('patient_allergies', [
            'patient_id' => $primary->id,
            'allergen' => 'Penisilin',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'record_id' => $duplicate->id,
            'action' => 'patient.merged',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function createUserWithRole(Role $role, array $attributes = []): User
    {
        $user = User::factory()->create(['clinic_id' => $this->clinic->id, ...$attributes]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $this->clinic->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'assigned_at' => now(),
        ]);

        return $user;
    }
}
