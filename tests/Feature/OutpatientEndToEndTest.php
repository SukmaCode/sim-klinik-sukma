<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabResult;
use App\Modules\Laboratory\Models\LabTest;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\LabMasterSeeder;
use Database\Seeders\PharmacyMasterSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OutpatientEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_outpatient_journey_across_all_six_modules(): void
    {
        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class, LabMasterSeeder::class]);
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $admin = $this->createUser($clinic->id, 'administrasi', 'Admin E2E');
        $nurse = $this->createUser($clinic->id, 'perawat', 'Perawat E2E');
        $doctor = $this->createUser($clinic->id, 'dokter', 'Dokter E2E');
        $labStaff = $this->createUser($clinic->id, 'laboratorium', 'Analis E2E');
        $pharmacist = $this->createUser($clinic->id, 'farmasi', 'Farmasi E2E');
        $cashier = $this->createUser($clinic->id, 'kasir', 'Kasir E2E');

        $this->seed(PharmacyMasterSeeder::class);

        $practitioner = Practitioner::query()->create([
            'clinic_id' => $clinic->id,
            'user_id' => $doctor->id,
            'practitioner_type' => 'doctor',
            'specialty' => 'Umum',
            'is_active' => true,
        ]);

        $poliUmum = QueueType::query()->where('clinic_id', $clinic->id)->where('code', 'A')->firstOrFail();
        $srvUmum = ServiceCatalog::query()->where('clinic_id', $clinic->id)->where('service_code', 'SRV-UMUM')->firstOrFail();
        $srvTind = ServiceCatalog::query()->where('clinic_id', $clinic->id)->where('service_code', 'SRV-TIND-01')->firstOrFail();
        $gds = LabTest::query()->where('clinic_id', $clinic->id)->where('test_code', 'LAB-GDS')->firstOrFail();
        $pcm = Medicine::query()->where('clinic_id', $clinic->id)->where('medicine_code', 'OBT-PCM-500')->firstOrFail();
        $pcmBatch = MedicineBatch::query()->where('clinic_id', $clinic->id)->where('medicine_id', $pcm->id)->firstOrFail();
        $cash = PaymentMethod::query()->where('clinic_id', $clinic->id)->where('code', 'CASH')->firstOrFail();
        $transfer = PaymentMethod::query()->where('clinic_id', $clinic->id)->where('code', 'TRANSFER')->firstOrFail();

        // 1. Admin creates patient
        $this->actingAs($admin)->post('/patients', [
            'full_name' => 'Pasien Perjalanan Lengkap',
            'sex' => 'female',
            'date_of_birth' => '1992-05-10',
        ])->assertRedirect();

        $patient = Patient::query()->where('full_name', 'Pasien Perjalanan Lengkap')->firstOrFail();

        // 2. Admin registers walk-in visit with consultation service (50.000)
        $this->actingAs($admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $poliUmum->id,
            'primary_practitioner_id' => $practitioner->id,
            'service_id' => $srvUmum->id,
            'payment_guarantee' => 'Umum',
            'chief_complaint' => 'Demam dan nyeri kepala',
        ])->assertRedirect('/visits');

        $visit = Visit::query()->where('patient_id', $patient->id)->firstOrFail();

        // 3. Nurse records vitals
        $this->actingAs($nurse)->post("/rme/visits/{$visit->id}/vitals", [
            'systolic_mmhg' => 118,
            'diastolic_mmhg' => 76,
            'temperature_c' => 38.1,
            'weight_kg' => 55,
            'height_cm' => 162,
        ])->assertRedirect("/rme/visits/{$visit->id}");

        // 4. Doctor writes SOAP + action (40.000) + prescription (10 x 1.000 = 10.000)
        $this->actingAs($doctor)->post("/rme/visits/{$visit->id}/records", [
            'record_type' => 'doctor_note',
            'subjective' => 'Demam sejak kemarin',
            'objective' => 'Suhu 38.1 C',
            'assessment' => 'Observasi febris',
            'plan' => 'Paracetamol 3x1 bila demam',
            'diagnoses' => [
                ['diagnosis_code' => 'R50.9', 'diagnosis_name' => 'Demam tidak spesifik', 'diagnosis_type' => 'primary'],
            ],
            'clinical_actions' => [
                ['action_name' => 'Tindakan Kompres & Observasi', 'service_id' => $srvTind->id, 'performed_by' => $practitioner->id],
            ],
        ])->assertRedirect("/rme/visits/{$visit->id}");

        $this->actingAs($doctor)->post('/pharmacy/prescriptions', [
            'visit_id' => $visit->id,
            'items' => [
                ['medicine_id' => $pcm->id, 'quantity_prescribed' => 10, 'frequency' => '3 x 1'],
            ],
        ])->assertRedirect();

        // Doctor also orders lab test LAB-GDS (25.000)
        $this->actingAs($doctor)->post('/lab/orders', [
            'visit_id' => $visit->id,
            'priority' => 'routine',
            'test_ids' => [$gds->id],
        ])->assertRedirect();

        // Stock must NOT decrease on prescription
        $this->assertDatabaseHas('medicine_batches', ['id' => $pcmBatch->id, 'on_hand_quantity' => '200.000']);

        $record = MedicalRecord::query()->where('visit_id', $visit->id)->firstOrFail();
        $this->actingAs($doctor)->post("/rme/records/{$record->id}/sign")->assertRedirect();

        // Visit should move to follow_up_required because prescription & lab are queued
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'follow_up_required']);

        // Cannot complete visit while prescription & lab pending
        $this->actingAs($cashier)->post("/billing/visits/{$visit->id}/complete")->assertSessionHasErrors('status');

        // 5. Pharmacist dispenses 10 tablets via FEFO (lab is still pending -> visit stays follow_up_required)
        $rx = Prescription::query()->where('visit_id', $visit->id)->firstOrFail();
        $rxItem = PrescriptionItem::query()->where('prescription_id', $rx->id)->firstOrFail();

        $this->actingAs($pharmacist)->post("/pharmacy/prescriptions/{$rx->id}/dispense", [
            'items' => [
                [
                    'prescription_item_id' => $rxItem->id,
                    'medicine_batch_id' => $pcmBatch->id,
                    'quantity_dispensed' => 10,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('medicine_batches', ['id' => $pcmBatch->id, 'on_hand_quantity' => '190.000']);
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'follow_up_required']);

        // 5b. Lab staff receives sample, enters & validates result -> visit moves to ready_to_close
        $labOrder = LabOrder::query()->where('visit_id', $visit->id)->firstOrFail();
        $labItem = LabOrderItem::query()->where('lab_order_id', $labOrder->id)->firstOrFail();

        $this->actingAs($labStaff)->post("/lab/orders/{$labOrder->id}/samples", [
            'specimen_type' => 'Darah Kapiler',
            'status' => 'received',
        ])->assertRedirect();

        $this->actingAs($labStaff)->post("/lab/items/{$labItem->id}/result", [
            'result_numeric' => 110,
            'result_unit' => 'mg/dL',
            'reference_min' => 70,
            'reference_max' => 140,
            'qualitative_flag' => 'normal',
        ])->assertRedirect();

        $labResult = LabResult::query()->where('lab_order_item_id', $labItem->id)->firstOrFail();
        $this->actingAs($labStaff)->post("/lab/results/{$labResult->id}/validate")->assertRedirect();

        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'ready_to_close']);

        // 6. Cashier generates invoice (50.000 + 40.000 + 10.000 + 25.000 = 125.000)
        $this->actingAs($cashier)->post("/billing/visits/{$visit->id}/invoice")->assertRedirect();
        $invoice = Invoice::query()->where('visit_id', $visit->id)->firstOrFail();
        $this->assertSame(125000.0, $invoice->total_amount);

        // Cannot complete visit while invoice unpaid
        $this->actingAs($cashier)->post("/billing/visits/{$visit->id}/complete")->assertSessionHasErrors('status');

        // Cashier must open shift before accepting payments
        $this->actingAs($cashier)->post('/billing/shifts/open', ['opening_cash' => 200000])->assertRedirect('/billing/shifts');

        // Split payment: Cash 75.000 + Transfer 50.000
        $this->actingAs($cashier)->post("/billing/invoices/{$invoice->id}/payments", [
            'payment_method_id' => $cash->id,
            'amount' => 75000,
        ])->assertRedirect();

        $this->actingAs($cashier)->post("/billing/invoices/{$invoice->id}/payments", [
            'payment_method_id' => $transfer->id,
            'amount' => 50000,
        ])->assertRedirect();

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'balance_due' => '0.00']);

        // 7. Complete visit -> completed
        $this->actingAs($cashier)->post("/billing/visits/{$visit->id}/complete")->assertRedirect();
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'completed']);
        $this->assertNotNull(Visit::query()->findOrFail($visit->id)->completed_at);
    }

    private function createUser(string $clinicId, string $slug, string $name): User
    {
        $role = Role::query()->where('clinic_id', $clinicId)->where('slug', $slug)->firstOrFail();
        $user = User::factory()->create(['clinic_id' => $clinicId, 'name' => $name]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $clinicId,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'assigned_at' => now(),
        ]);

        return $user;
    }
}
