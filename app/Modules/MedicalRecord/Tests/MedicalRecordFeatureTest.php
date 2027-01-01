<?php

namespace App\Modules\MedicalRecord\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\PharmacyMasterSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MedicalRecordFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $doctor;

    private User $nurse;

    private User $owner;

    private Practitioner $doctorPractitioner;

    private Visit $visit;

    private ServiceCatalog $actionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);

        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->doctor = $this->createUserWithRole('dokter', 'Dr. Uji');
        $this->nurse = $this->createUserWithRole('perawat', 'Ns. Uji');
        $this->owner = $this->createUserWithRole('owner', 'Owner Uji');

        $this->seed(PharmacyMasterSeeder::class);

        $this->doctorPractitioner = Practitioner::query()->create([
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->doctor->id,
            'practitioner_type' => 'doctor',
            'specialty' => 'Umum',
            'is_active' => true,
        ]);

        $this->actionService = ServiceCatalog::query()->where('clinic_id', $this->clinic->id)->where('service_code', 'SRV-TIND-01')->firstOrFail();

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202701-0100',
            'full_name' => 'Pasien RME Uji',
            'status' => 'active',
        ]);

        $this->visit = Visit::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_number' => 'VIS-20270101-0001',
            'patient_id' => $patient->id,
            'primary_practitioner_id' => $this->doctorPractitioner->id,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'in_service',
            'payment_guarantee' => 'Umum',
            'registered_at' => now(),
            'created_by' => $this->doctor->id,
        ]);
    }

    public function test_nurse_can_record_vitals_with_bmi_and_only_nursing_assessment(): void
    {
        $this->actingAs($this->nurse)
            ->post("/rme/visits/{$this->visit->id}/vitals", [
                'systolic_mmhg' => 120,
                'diastolic_mmhg' => 80,
                'heart_rate_bpm' => 78,
                'temperature_c' => 36.8,
                'oxygen_saturation' => 98,
                'weight_kg' => 64,
                'height_cm' => 160,
                'pain_scale' => 2,
            ])
            ->assertRedirect("/rme/visits/{$this->visit->id}");

        $this->assertDatabaseHas('vital_signs', [
            'visit_id' => $this->visit->id,
            'bmi' => '25.00',
        ]);

        $this->actingAs($this->nurse)
            ->post("/rme/visits/{$this->visit->id}/records", [
                'record_type' => 'doctor_note',
                'subjective' => 'Tidak boleh',
            ])
            ->assertSessionHasErrors('record_type');

        $this->actingAs($this->nurse)
            ->post("/rme/visits/{$this->visit->id}/records", [
                'record_type' => 'nursing_assessment',
                'subjective' => 'Pasien mengeluh demam ringan',
            ])
            ->assertRedirect("/rme/visits/{$this->visit->id}");

        $this->assertDatabaseHas('medical_records', [
            'visit_id' => $this->visit->id,
            'record_type' => 'nursing_assessment',
            'status' => 'draft',
        ]);
    }

    public function test_doctor_record_sign_is_immutable_and_amendment_is_append_only(): void
    {
        $this->actingAs($this->doctor)
            ->post("/rme/visits/{$this->visit->id}/records", [
                'record_type' => 'doctor_note',
                'subjective' => 'Batuk kering 3 hari',
                'objective' => 'Faring hiperemis',
                'assessment' => 'ISPA akut',
                'plan' => 'Istirahat dan terapi simptomatik',
                'diagnoses' => [
                    ['diagnosis_code' => 'J06.9', 'diagnosis_name' => 'Infeksi saluran napas atas', 'diagnosis_type' => 'primary'],
                ],
                'clinical_actions' => [
                    [
                        'action_name' => 'Tindakan Rawat Luka Ringan',
                        'service_id' => $this->actionService->id,
                        'performed_by' => $this->doctorPractitioner->id,
                    ],
                ],
            ])
            ->assertRedirect("/rme/visits/{$this->visit->id}");

        $record = MedicalRecord::query()->where('visit_id', $this->visit->id)->firstOrFail();

        // Linked clinical action must create billable visit_services entry
        $this->assertDatabaseHas('visit_services', [
            'visit_id' => $this->visit->id,
            'service_id' => $this->actionService->id,
        ]);

        // View visit logs 'view' access
        $this->actingAs($this->doctor)->get("/rme/visits/{$this->visit->id}")->assertOk();
        $this->assertDatabaseHas('medical_record_access_logs', [
            'medical_record_id' => $record->id,
            'action' => 'view',
        ]);

        // Sign record -> visit transitions to ready_to_close (no active prescription)
        $this->actingAs($this->doctor)->post("/rme/records/{$record->id}/sign")->assertRedirect();
        $this->assertDatabaseHas('medical_records', ['id' => $record->id, 'status' => 'signed']);
        $this->assertDatabaseHas('visits', ['id' => $this->visit->id, 'status' => 'ready_to_close']);

        // Cannot edit signed record through HTTP
        $this->actingAs($this->doctor)
            ->put("/rme/records/{$record->id}", ['subjective' => 'Diubah'])
            ->assertSessionHasErrors('record');

        // Amendment v2 & v3
        $this->actingAs($this->doctor)
            ->post("/rme/records/{$record->id}/amend", [
                'reason' => 'Klarifikasi temuan fisik tambahan',
                'assessment' => 'ISPA akut dengan rinitis ringan',
            ])
            ->assertRedirect();

        $this->actingAs($this->doctor)
            ->post("/rme/records/{$record->id}/amend", [
                'reason' => 'Penambahan edukasi kontrol',
                'plan' => 'Kontrol ulang 3 hari jika demam menetap',
            ])
            ->assertRedirect();

        $this->assertSame(2, DB::table('medical_record_amendments')->where('medical_record_id', $record->id)->count());
        $this->assertDatabaseHas('medical_record_amendments', ['medical_record_id' => $record->id, 'version_number' => 2]);
        $this->assertDatabaseHas('medical_record_amendments', ['medical_record_id' => $record->id, 'version_number' => 3]);

        // Trigger blocks direct UPDATE on signed medical_records
        try {
            DB::table('medical_records')->where('id', $record->id)->update(['status' => 'voided']);
            $this->fail('MySQL trigger must block updating signed medical_records.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        // Trigger blocks direct UPDATE on medical_record_amendments
        $this->expectException(QueryException::class);
        DB::table('medical_record_amendments')->where('medical_record_id', $record->id)->update(['reason' => 'diubah']);
    }

    public function test_owner_without_clinical_permission_cannot_access_rme(): void
    {
        $this->actingAs($this->owner)->get('/rme')->assertStatus(403);
        $this->actingAs($this->owner)->get("/rme/visits/{$this->visit->id}")->assertStatus(403);
    }

    private function createUserWithRole(string $slug, string $name): User
    {
        $role = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', $slug)->firstOrFail();
        $user = User::factory()->create(['clinic_id' => $this->clinic->id, 'name' => $name]);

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
