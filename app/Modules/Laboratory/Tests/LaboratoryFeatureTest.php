<?php

namespace App\Modules\Laboratory\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabResult;
use App\Modules\Laboratory\Models\LabTest;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\LabMasterSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LaboratoryFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $doctor;

    private User $nurse;

    private User $labStaff;

    private User $cashier;

    private User $owner;

    private Visit $visit;

    private LabTest $gds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class, LabMasterSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $this->doctor = $this->createUserWithRole('dokter', 'Dr. Lab');
        $this->nurse = $this->createUserWithRole('perawat', 'Ns. Lab');
        $this->labStaff = $this->createUserWithRole('laboratorium', 'Analis Uji');
        $this->cashier = $this->createUserWithRole('kasir', 'Kasir Lab');
        $this->owner = $this->createUserWithRole('owner', 'Owner Lab');

        $this->gds = LabTest::query()
            ->where('clinic_id', $this->clinic->id)
            ->where('test_code', 'LAB-GDS')
            ->firstOrFail();

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202702-0001',
            'full_name' => 'Pasien Lab Uji',
            'status' => 'active',
        ]);

        $this->visit = Visit::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_number' => 'VIS-20270201-0001',
            'patient_id' => $patient->id,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'follow_up_required',
            'payment_guarantee' => 'Umum',
            'registered_at' => now(),
            'created_by' => $this->doctor->id,
        ]);

        MedicalRecord::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_id' => $this->visit->id,
            'patient_id' => $patient->id,
            'record_type' => 'doctor_note',
            'author_user_id' => $this->doctor->id,
            'signed_by' => $this->doctor->id,
            'signed_at' => now(),
            'status' => 'signed',
            'subjective' => 'Lemas',
            'assessment' => 'Suspek hiperglikemia',
        ]);
    }

    public function test_lab_master_crud_and_rbac(): void
    {
        $this->actingAs($this->cashier)->get('/lab/tests')->assertStatus(403);
        $this->actingAs($this->owner)->post('/lab/tests', [
            'test_code' => 'LAB-HB',
            'name' => 'Hemoglobin',
            'specimen_type' => 'Darah EDTA',
            'default_unit' => 'g/dL',
            'reference_range' => '12 - 16 g/dL',
            'default_price' => 20000,
        ])->assertRedirect('/lab/tests');

        $this->assertDatabaseHas('lab_tests', [
            'clinic_id' => $this->clinic->id,
            'test_code' => 'LAB-HB',
            'default_price' => '20000.00',
        ]);

        $this->actingAs($this->nurse)->post('/lab/orders', [
            'visit_id' => $this->visit->id,
            'test_ids' => [$this->gds->id],
        ])->assertStatus(403);

        $this->actingAs($this->owner)->post("/lab/orders", [
            'visit_id' => $this->visit->id,
            'test_ids' => [$this->gds->id],
        ])->assertStatus(403);
    }

    public function test_full_lab_workflow_versioned_correction_trigger_and_billing_gate(): void
    {
        // Doctor orders GDS
        $this->actingAs($this->doctor)->post('/lab/orders', [
            'visit_id' => $this->visit->id,
            'priority' => 'urgent',
            'test_ids' => [$this->gds->id],
            'notes' => 'Cek segera',
        ])->assertRedirect();

        $order = LabOrder::query()->where('visit_id', $this->visit->id)->firstOrFail();
        $item = LabOrderItem::query()->where('lab_order_id', $order->id)->firstOrFail();

        // Visit cannot complete while lab order is pending
        try {
            app(VisitGateway::class)->completeVisitIfEligible($this->clinic->id, $this->visit->id, $this->cashier);
            $this->fail('Visit must not complete while lab order is pending.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Sample rejected requires reason
        $this->actingAs($this->labStaff)->post("/lab/orders/{$order->id}/samples", [
            'specimen_type' => 'Darah Kapiler',
            'status' => 'rejected',
            'rejection_reason' => '',
        ])->assertSessionHasErrors('rejection_reason');

        // Record needs_recollection then received sample
        $this->actingAs($this->labStaff)->post("/lab/orders/{$order->id}/samples", [
            'specimen_type' => 'Darah Kapiler',
            'status' => 'needs_recollection',
            'rejection_reason' => 'Volume kurang',
        ])->assertRedirect();
        $this->assertDatabaseHas('lab_orders', ['id' => $order->id, 'status' => 'needs_recollection']);

        $this->actingAs($this->labStaff)->post("/lab/orders/{$order->id}/samples", [
            'specimen_type' => 'Darah Vena',
            'status' => 'received',
        ])->assertRedirect();
        $this->assertDatabaseHas('lab_orders', ['id' => $order->id, 'status' => 'sample_collected']);

        // Enter draft result (must NOT appear as final in print view)
        $this->actingAs($this->labStaff)->post("/lab/items/{$item->id}/result", [
            'result_numeric' => 185,
            'result_unit' => 'mg/dL',
            'reference_min' => 70,
            'reference_max' => 140,
            'qualitative_flag' => 'high',
            'interpretation' => 'Di atas batas normal',
        ])->assertRedirect();

        $result = LabResult::query()->where('lab_order_item_id', $item->id)->firstOrFail();
        $this->assertSame('draft', $result->status);

        $this->actingAs($this->doctor)
            ->get("/lab/orders/{$order->id}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Laboratory::LabResultPrint', false)
                ->has('items', 0)
            );

        // Validate final result -> order validated & visit ready_to_close
        $this->actingAs($this->labStaff)->post("/lab/results/{$result->id}/validate")->assertRedirect();
        $this->assertDatabaseHas('lab_orders', ['id' => $order->id, 'status' => 'validated']);
        $this->assertDatabaseHas('visits', ['id' => $this->visit->id, 'status' => 'ready_to_close']);

        // Corrected versions v2 & v3
        $this->actingAs($this->labStaff)->post("/lab/results/{$result->id}/correct", [
            'correction_reason' => 'Kalibrasi ulang alat glukometer',
            'result_numeric' => 162,
            'qualitative_flag' => 'high',
        ])->assertRedirect();

        $this->actingAs($this->labStaff)->post("/lab/results/{$result->id}/correct", [
            'correction_reason' => 'Verifikasi ganda sampel serum',
            'result_numeric' => 158,
            'qualitative_flag' => 'high',
        ])->assertRedirect();

        $this->assertDatabaseHas('lab_results', ['id' => $result->id, 'status' => 'corrected', 'result_numeric' => '158.000000']);
        $this->assertDatabaseHas('lab_result_versions', ['lab_result_id' => $result->id, 'version_number' => 2]);
        $this->assertDatabaseHas('lab_result_versions', ['lab_result_id' => $result->id, 'version_number' => 3]);

        // Cashier generates invoice -> includes lab item (25.000), deduplicated on second call
        $this->actingAs($this->cashier)->post("/billing/visits/{$this->visit->id}/invoice")->assertRedirect();
        $invoice = Invoice::query()->where('visit_id', $this->visit->id)->firstOrFail();
        $this->assertSame(25000.0, $invoice->total_amount);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'item_type' => 'lab',
            'source_type' => 'lab_order_items',
            'source_id' => $item->id,
        ]);

        $this->actingAs($this->cashier)->post("/billing/visits/{$this->visit->id}/invoice")
            ->assertSessionHasErrors('invoice');

        // Print view now shows 1 final corrected item
        $this->actingAs($this->doctor)
            ->get("/lab/orders/{$order->id}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Laboratory::LabResultPrint', false)
                ->has('items', 1)
                ->where('items.0.status', 'corrected')
            );

        // Verify MySQL append-only trigger blocks UPDATE on lab_result_versions
        $this->expectException(QueryException::class);
        DB::table('lab_result_versions')->where('lab_result_id', $result->id)->update(['correction_reason' => 'diubah']);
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
