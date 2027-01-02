<?php

namespace App\Modules\Pharmacy\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Dispensing;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Pharmacy\Models\PurchaseOrder;
use App\Modules\Pharmacy\Models\StockOpname;
use App\Modules\Pharmacy\Models\StockOpnameItem;
use App\Modules\Pharmacy\Models\Supplier;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\PharmacyMasterSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PharmacyProcurementOpnameTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $pharmacist;

    private User $doctor;

    private Medicine $pcm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->pharmacist = $this->createUser('farmasi', 'Apt. Pengadaan');
        $this->doctor = $this->createUser('dokter', 'Dr. Pengadaan');

        $this->seed(PharmacyMasterSeeder::class);
        $this->pcm = Medicine::query()->where('clinic_id', $this->clinic->id)->where('medicine_code', 'OBT-PCM-500')->firstOrFail();
    }

    public function test_supplier_po_goods_receipt_and_stock_opname(): void
    {
        $this->actingAs($this->pharmacist)->post('/pharmacy/suppliers', [
            'supplier_code' => 'SUP-01',
            'name' => 'PBF Sehat Sentosa',
            'phone' => '0215551234',
        ])->assertRedirect();

        $supplier = Supplier::query()->where('supplier_code', 'SUP-01')->firstOrFail();

        $this->actingAs($this->pharmacist)->post('/pharmacy/purchase-orders', [
            'supplier_id' => $supplier->id,
            'items' => [
                ['medicine_id' => $this->pcm->id, 'quantity_ordered' => 50, 'unit_cost' => 450],
            ],
        ])->assertRedirect();

        $po = PurchaseOrder::query()->with('items')->firstOrFail();
        $this->assertSame(22500.0, $po->subtotal);

        $this->actingAs($this->pharmacist)->post('/pharmacy/goods-receipts', [
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $po->id,
            'items' => [
                [
                    'medicine_id' => $this->pcm->id,
                    'purchase_order_item_id' => $po->items->first()->id,
                    'batch_number' => 'BATCH-PO-01',
                    'expiry_date' => now()->addMonths(18)->toDateString(),
                    'quantity_received' => 50,
                    'unit_cost' => 450,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', ['id' => $po->id, 'status' => 'received']);
        $this->assertDatabaseHas('medicine_batches', ['batch_number' => 'BATCH-PO-01', 'on_hand_quantity' => '50.000']);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'purchase_receipt', 'quantity_delta' => '50.000']);

        // Stock opname adjusts only non-zero variance
        $this->actingAs($this->pharmacist)->post('/pharmacy/opnames', ['notes' => 'Opname uji'])->assertRedirect();
        $opname = StockOpname::query()->firstOrFail();
        $batch = MedicineBatch::query()->where('batch_number', 'BATCH-PO-01')->firstOrFail();
        $targetItem = StockOpnameItem::query()->where('stock_opname_id', $opname->id)->where('medicine_batch_id', $batch->id)->firstOrFail();

        $this->actingAs($this->pharmacist)->post("/pharmacy/opnames/{$opname->id}/counts", [
            'items' => [
                ['id' => $targetItem->id, 'counted_quantity' => 47, 'notes' => 'Selisih 3 tablet'],
            ],
        ])->assertRedirect();

        $this->actingAs($this->pharmacist)->post("/pharmacy/opnames/{$opname->id}/approve")->assertRedirect();
        $this->assertDatabaseHas('stock_opnames', ['id' => $opname->id, 'status' => 'approved']);
        $this->assertDatabaseHas('medicine_batches', ['id' => $batch->id, 'on_hand_quantity' => '47.000']);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_batch_id' => $batch->id,
            'movement_type' => 'stock_opname',
            'quantity_delta' => '-3.000',
        ]);
        $this->assertSame(1, DB::table('stock_movements')->where('source_id', $opname->id)->count());
    }

    public function test_cancel_dispensing_restores_stock_via_return_in(): void
    {
        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202702-0700',
            'full_name' => 'Pasien Batal Serah',
            'status' => 'active',
        ]);
        $visit = Visit::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_number' => 'VIS-20270201-0700',
            'patient_id' => $patient->id,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'follow_up_required',
            'payment_guarantee' => 'Umum',
            'registered_at' => now(),
            'created_by' => $this->doctor->id,
        ]);

        $batch = MedicineBatch::query()->where('medicine_id', $this->pcm->id)->firstOrFail();

        $this->actingAs($this->doctor)->post('/pharmacy/prescriptions', [
            'visit_id' => $visit->id,
            'items' => [['medicine_id' => $this->pcm->id, 'quantity_prescribed' => 10]],
        ])->assertRedirect();

        $rx = Prescription::query()->where('visit_id', $visit->id)->firstOrFail();
        $rxItem = PrescriptionItem::query()->where('prescription_id', $rx->id)->firstOrFail();

        $this->actingAs($this->pharmacist)->post("/pharmacy/prescriptions/{$rx->id}/dispense", [
            'items' => [['prescription_item_id' => $rxItem->id, 'medicine_batch_id' => $batch->id, 'quantity_dispensed' => 10]],
        ])->assertRedirect();

        $this->assertDatabaseHas('medicine_batches', ['id' => $batch->id, 'on_hand_quantity' => '190.000']);

        $dispensing = Dispensing::query()->where('prescription_id', $rx->id)->firstOrFail();
        $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/{$dispensing->id}/cancel", [
            'reason' => 'Pasien membatalkan pembelian obat',
        ])->assertRedirect();

        $this->assertDatabaseHas('dispensings', ['id' => $dispensing->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('medicine_batches', ['id' => $batch->id, 'on_hand_quantity' => '200.000']);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_batch_id' => $batch->id,
            'movement_type' => 'return_in',
            'quantity_delta' => '10.000',
        ]);
        $this->assertDatabaseHas('prescriptions', ['id' => $rx->id, 'status' => 'queued']);
    }

    private function createUser(string $slug, string $name): User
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
