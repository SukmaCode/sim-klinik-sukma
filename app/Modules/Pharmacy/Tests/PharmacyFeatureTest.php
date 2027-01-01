<?php

namespace App\Modules\Pharmacy\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Pharmacy\Services\InventoryService;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\PharmacyMasterSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PharmacyFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $doctor;

    private User $pharmacist;

    private User $cashier;

    private Visit $visit;

    private Medicine $paracetamol;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $this->doctor = $this->createUserWithRole('dokter', 'Dr. Farmasi');
        $this->pharmacist = $this->createUserWithRole('farmasi', 'Apt. Uji');
        $this->cashier = $this->createUserWithRole('kasir', 'Kasir Uji');

        $this->seed(PharmacyMasterSeeder::class);

        $this->paracetamol = Medicine::query()
            ->where('clinic_id', $this->clinic->id)
            ->where('medicine_code', 'OBT-PCM-500')
            ->firstOrFail();

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202701-0200',
            'full_name' => 'Pasien Farmasi Uji',
            'status' => 'active',
        ]);

        $this->visit = Visit::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_number' => 'VIS-20270101-0002',
            'patient_id' => $patient->id,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'in_service',
            'payment_guarantee' => 'Umum',
            'registered_at' => now(),
            'created_by' => $this->doctor->id,
        ]);
    }

    public function test_prescription_does_not_deduct_stock_and_fefo_places_null_expiry_last(): void
    {
        // Add a batch with NULL expiry and a batch expiring sooner than seeded 12-month batch
        $nullBatch = MedicineBatch::query()->create([
            'clinic_id' => $this->clinic->id,
            'medicine_id' => $this->paracetamol->id,
            'batch_number' => 'BATCH-NULL-ED',
            'expiry_date' => null,
            'received_date' => now()->subDays(10)->toDateString(),
            'on_hand_quantity' => 50,
            'reserved_quantity' => 0,
            'status' => 'available',
        ]);

        $soonBatch = MedicineBatch::query()->create([
            'clinic_id' => $this->clinic->id,
            'medicine_id' => $this->paracetamol->id,
            'batch_number' => 'BATCH-SOON-ED',
            'expiry_date' => now()->addDays(20)->toDateString(),
            'received_date' => now()->toDateString(),
            'on_hand_quantity' => 10,
            'reserved_quantity' => 0,
            'status' => 'available',
        ]);

        $fefo = app(InventoryService::class)->fefoBatchesForMedicine($this->clinic->id, $this->paracetamol->id);
        $this->assertSame($soonBatch->batch_number, $fefo[0]['batch_number']);
        $this->assertSame($nullBatch->batch_number, $fefo[count($fefo) - 1]['batch_number']);
        $this->assertTrue($fefo[0]['expiring_soon']);

        $totalBefore = (float) MedicineBatch::query()->where('medicine_id', $this->paracetamol->id)->sum('on_hand_quantity');

        $this->actingAs($this->doctor)
            ->post('/pharmacy/prescriptions', [
                'visit_id' => $this->visit->id,
                'items' => [
                    [
                        'medicine_id' => $this->paracetamol->id,
                        'quantity_prescribed' => 10,
                        'frequency' => '3 x 1',
                    ],
                ],
            ])
            ->assertRedirect();

        $totalAfter = (float) MedicineBatch::query()->where('medicine_id', $this->paracetamol->id)->sum('on_hand_quantity');
        $this->assertSame($totalBefore, $totalAfter);
    }

    public function test_dispensing_deducts_stock_marks_depleted_and_stock_movements_are_append_only(): void
    {
        $expiredBatch = MedicineBatch::query()->create([
            'clinic_id' => $this->clinic->id,
            'medicine_id' => $this->paracetamol->id,
            'batch_number' => 'BATCH-EXPIRED',
            'expiry_date' => now()->subDay()->toDateString(),
            'received_date' => now()->subYear()->toDateString(),
            'on_hand_quantity' => 20,
            'reserved_quantity' => 0,
            'status' => 'available',
        ]);

        $smallBatch = MedicineBatch::query()->create([
            'clinic_id' => $this->clinic->id,
            'medicine_id' => $this->paracetamol->id,
            'batch_number' => 'BATCH-EXACT-10',
            'expiry_date' => now()->addDays(15)->toDateString(),
            'received_date' => now()->toDateString(),
            'on_hand_quantity' => 10,
            'reserved_quantity' => 0,
            'status' => 'available',
        ]);

        $this->actingAs($this->doctor)->post('/pharmacy/prescriptions', [
            'visit_id' => $this->visit->id,
            'items' => [
                ['medicine_id' => $this->paracetamol->id, 'quantity_prescribed' => 10],
            ],
        ]);

        $rx = Prescription::query()->where('visit_id', $this->visit->id)->firstOrFail();
        $rxItem = PrescriptionItem::query()->where('prescription_id', $rx->id)->firstOrFail();

        // Expired batch rejected
        $this->actingAs($this->pharmacist)
            ->post("/pharmacy/prescriptions/{$rx->id}/dispense", [
                'items' => [
                    [
                        'prescription_item_id' => $rxItem->id,
                        'medicine_batch_id' => $expiredBatch->id,
                        'quantity_dispensed' => 10,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        // Dispense exact 10 from smallBatch -> depleted
        $this->actingAs($this->pharmacist)
            ->post("/pharmacy/prescriptions/{$rx->id}/dispense", [
                'items' => [
                    [
                        'prescription_item_id' => $rxItem->id,
                        'medicine_batch_id' => $smallBatch->id,
                        'quantity_dispensed' => 10,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('medicine_batches', [
            'id' => $smallBatch->id,
            'on_hand_quantity' => '0.000',
            'status' => 'depleted',
        ]);
        $this->assertDatabaseHas('prescriptions', ['id' => $rx->id, 'status' => 'dispensed']);
        $this->assertDatabaseHas('dispensing_items', [
            'prescription_item_id' => $rxItem->id,
            'quantity_dispensed' => '10.000',
            'unit_price_snapshot' => '1000.00',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_batch_id' => $smallBatch->id,
            'movement_type' => 'dispensing',
            'quantity_delta' => '-10.000',
            'quantity_after' => '0.000',
        ]);

        // Verify MySQL append-only trigger blocks DELETE on stock_movements
        $this->expectException(QueryException::class);
        DB::table('stock_movements')->where('medicine_batch_id', $smallBatch->id)->delete();
    }

    public function test_unauthorized_role_cannot_access_pharmacy(): void
    {
        $this->actingAs($this->cashier)->get('/pharmacy')->assertStatus(403);
        $this->actingAs($this->cashier)->get('/pharmacy/inventory')->assertStatus(403);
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
