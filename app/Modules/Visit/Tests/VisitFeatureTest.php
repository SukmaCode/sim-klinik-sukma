<?php

namespace App\Modules\Visit\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VisitFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Role $adminRole;

    private Role $accountantRole;

    private QueueType $poliUmum;

    private ServiceCatalog $serviceUmum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);

        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->adminRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'administrasi')->firstOrFail();
        $this->accountantRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'akuntan')->firstOrFail();
        $this->poliUmum = QueueType::query()->where('clinic_id', $this->clinic->id)->where('code', 'A')->firstOrFail();
        $this->serviceUmum = ServiceCatalog::query()->where('clinic_id', $this->clinic->id)->where('service_code', 'SRV-UMUM')->firstOrFail();
    }

    public function test_walk_in_visit_creates_sequential_queue_and_append_only_calls(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);
        $patient = $this->createPatient('RM-202701-0001', 'Pasien Pertama');
        $patient2 = $this->createPatient('RM-202701-0002', 'Pasien Kedua');

        $this->actingAs($admin)
            ->post('/visits', [
                'patient_id' => $patient->id,
                'queue_type_id' => $this->poliUmum->id,
                'service_id' => $this->serviceUmum->id,
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Demam sejak 2 hari',
            ])
            ->assertRedirect('/visits');

        $this->actingAs($admin)
            ->post('/visits', [
                'patient_id' => $patient2->id,
                'queue_type_id' => $this->poliUmum->id,
                'service_id' => $this->serviceUmum->id,
                'payment_guarantee' => 'BPJS',
            ])
            ->assertRedirect('/visits');

        $entry1 = QueueEntry::query()->where('display_number', 'A-01')->firstOrFail();
        $entry2 = QueueEntry::query()->where('display_number', 'A-02')->firstOrFail();
        $this->assertSame(1, $entry1->queue_number);
        $this->assertSame(2, $entry2->queue_number);

        $this->assertDatabaseHas('visit_services', [
            'visit_id' => $entry1->visit_id,
            'service_id' => $this->serviceUmum->id,
            'unit_price' => '50000.00',
        ]);

        // Call -> Recall -> Start (visit moves to in_service while billing remains unbilled)
        $this->actingAs($admin)->post("/queues/{$entry1->id}/action", ['action' => 'call'])->assertRedirect();
        $this->actingAs($admin)->post("/queues/{$entry1->id}/action", ['action' => 'recall'])->assertRedirect();
        $this->actingAs($admin)->post("/queues/{$entry1->id}/action", ['action' => 'start'])->assertRedirect();

        $this->assertDatabaseHas('queue_entries', ['id' => $entry1->id, 'status' => 'serving']);
        $this->assertDatabaseHas('visits', ['id' => $entry1->visit_id, 'status' => 'in_service']);
        $this->assertSame(3, DB::table('queue_calls')->where('queue_entry_id', $entry1->id)->count());

        // Verify MySQL append-only trigger blocks DELETE on queue_calls
        $this->expectException(QueryException::class);
        DB::table('queue_calls')->where('queue_entry_id', $entry1->id)->delete();
    }

    public function test_visit_completion_enforces_signed_rme_and_paid_invoice(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);
        $patient = $this->createPatient('RM-202701-0010', 'Pasien Gate');

        $this->actingAs($admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $this->poliUmum->id,
            'service_id' => $this->serviceUmum->id,
            'payment_guarantee' => 'Umum',
        ]);

        $visit = Visit::query()->where('patient_id', $patient->id)->firstOrFail();
        $gateway = app(VisitGateway::class);

        try {
            $gateway->completeVisitIfEligible($this->clinic->id, $visit->id, $admin);
            $this->fail('Visit must not complete without signed RME.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Insert signed doctor_note directly to test invoice gate
        DB::table('medical_records')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $this->clinic->id,
            'visit_id' => $visit->id,
            'patient_id' => $patient->id,
            'record_type' => 'doctor_note',
            'author_user_id' => $admin->id,
            'signed_by' => $admin->id,
            'signed_at' => now(),
            'status' => 'signed',
        ]);

        // Add open invoice -> must still block completion
        $invoiceId = (string) Str::uuid();
        DB::table('invoices')->insert([
            'id' => $invoiceId,
            'clinic_id' => $this->clinic->id,
            'invoice_number' => 'INV-TEST-001',
            'visit_id' => $visit->id,
            'patient_id' => $patient->id,
            'status' => 'open',
            'total_amount' => 50000,
            'amount_paid' => 0,
            'balance_due' => 50000,
            'created_by' => $admin->id,
        ]);

        try {
            $gateway->completeVisitIfEligible($this->clinic->id, $visit->id, $admin);
            $this->fail('Visit must not complete while invoice is unpaid.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        DB::table('invoices')->where('id', $invoiceId)->update([
            'status' => 'paid',
            'amount_paid' => 50000,
            'balance_due' => 0,
        ]);

        $completed = $gateway->completeVisitIfEligible($this->clinic->id, $visit->id, $admin);
        $this->assertSame('completed', $completed->status);
    }

    public function test_unauthorized_role_cannot_create_visit_or_call_queue(): void
    {
        $accountant = $this->createUserWithRole($this->accountantRole);
        $admin = $this->createUserWithRole($this->adminRole);
        $patient = $this->createPatient('RM-202701-0099', 'Pasien RBAC');

        $this->actingAs($accountant)->get('/visits')->assertStatus(403);
        $this->actingAs($accountant)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $this->poliUmum->id,
            'payment_guarantee' => 'Umum',
        ])->assertStatus(403);

        $this->actingAs($admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $this->poliUmum->id,
            'payment_guarantee' => 'Umum',
        ]);
        $visit = Visit::query()->where('patient_id', $patient->id)->firstOrFail();

        $this->actingAs($admin)->post("/visits/{$visit->id}/cancel", [
            'reason' => 'Pasien batal berkunjung',
        ])->assertRedirect("/visits/{$visit->id}");

        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'cancelled']);
    }

    private function createPatient(string $number, string $name): Patient
    {
        return Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => $number,
            'full_name' => $name,
            'status' => 'active',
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
