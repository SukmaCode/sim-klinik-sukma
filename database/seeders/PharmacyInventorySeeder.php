<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PharmacyInventorySeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $actorId = DB::table('users')
            ->where('clinic_id', $clinic->id)
            ->where('username', 'farmasi')
            ->value('id')
            ?? DB::table('users')->where('clinic_id', $clinic->id)->value('id');

        $extraUnits = [
            ['unit_code' => 'TAB', 'unit_name' => 'Tablet'],
            ['unit_code' => 'KAP', 'unit_name' => 'Kapsul'],
            ['unit_code' => 'BTL', 'unit_name' => 'Botol'],
            ['unit_code' => 'STR', 'unit_name' => 'Strip'],
            ['unit_code' => 'SCH', 'unit_name' => 'Sachet'],
            ['unit_code' => 'TUB', 'unit_name' => 'Tube'],
            ['unit_code' => 'AMP', 'unit_name' => 'Ampul'],
        ];

        $unitMap = [];
        foreach ($extraUnits as $row) {
            $unit = Unit::query()->firstOrCreate(
                ['clinic_id' => $clinic->id, 'unit_code' => $row['unit_code']],
                ['unit_name' => $row['unit_name'], 'is_active' => true],
            );
            $unitMap[$row['unit_code']] = $unit->id;
        }

        $supplierMap = $this->seedSuppliers($clinic);

        $medicines = [
            [
                'medicine_code' => 'OBT-IBU-400',
                'name' => 'Ibuprofen 400 mg',
                'generic_name' => 'Ibuprofen',
                'brand_name' => 'Proris',
                'dosage_form' => 'Tablet',
                'strength' => '400 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 25,
                'default_selling_price' => 1500,
                'is_prescription' => true,
                'batches' => [
                    ['batch_number' => 'BATCH-IBU-01', 'expiry_date' => now()->addDays(40)->toDateString(), 'received_date' => now()->subMonths(5)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 850, 'qty' => 40, 'status' => 'available'],
                    ['batch_number' => 'BATCH-IBU-02', 'expiry_date' => now()->addMonths(14)->toDateString(), 'received_date' => now()->subDays(12)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 900, 'qty' => 120, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-CTM-4',
                'name' => 'Chlorpheniramine Maleate 4 mg (CTM)',
                'generic_name' => 'Chlorpheniramine Maleate',
                'brand_name' => 'CTM Generik',
                'dosage_form' => 'Tablet',
                'strength' => '4 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 30,
                'default_selling_price' => 500,
                'is_prescription' => false,
                'batches' => [
                    ['batch_number' => 'BATCH-CTM-EXP', 'expiry_date' => now()->subDays(20)->toDateString(), 'received_date' => now()->subMonths(14)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 200, 'qty' => 12, 'status' => 'expired'],
                    ['batch_number' => 'BATCH-CTM-01', 'expiry_date' => now()->addMonths(10)->toDateString(), 'received_date' => now()->subDays(25)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 250, 'qty' => 150, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-OMP-20',
                'name' => 'Omeprazole 20 mg',
                'generic_name' => 'Omeprazole',
                'brand_name' => 'Omeprazole Generik',
                'dosage_form' => 'Kapsul',
                'strength' => '20 mg',
                'unit_code' => 'KAP',
                'minimum_stock' => 20,
                'default_selling_price' => 2500,
                'is_prescription' => true,
                'batches' => [
                    ['batch_number' => 'BATCH-OMP-01', 'expiry_date' => now()->addMonths(8)->toDateString(), 'received_date' => now()->subDays(30)->toDateString(), 'supplier' => 'SUP-ENSEVAL', 'unit_cost' => 1400, 'qty' => 25, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-CET-10',
                'name' => 'Cetirizine 10 mg',
                'generic_name' => 'Cetirizine HCl',
                'brand_name' => 'Incidal',
                'dosage_form' => 'Tablet',
                'strength' => '10 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 20,
                'default_selling_price' => 1800,
                'is_prescription' => false,
                'batches' => [
                    ['batch_number' => 'BATCH-CET-01', 'expiry_date' => now()->addMonths(11)->toDateString(), 'received_date' => now()->subDays(20)->toDateString(), 'supplier' => 'SUP-ENSEVAL', 'unit_cost' => 950, 'qty' => 100, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-AML-5',
                'name' => 'Amlodipine 5 mg',
                'generic_name' => 'Amlodipine Besylate',
                'brand_name' => 'Norvask Generik',
                'dosage_form' => 'Tablet',
                'strength' => '5 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 30,
                'default_selling_price' => 1500,
                'is_prescription' => true,
                'batches' => [
                    ['batch_number' => 'BATCH-AML-01', 'expiry_date' => now()->addMonths(10)->toDateString(), 'received_date' => now()->subDays(40)->toDateString(), 'supplier' => 'SUP-APL', 'unit_cost' => 750, 'qty' => 180, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-MET-500',
                'name' => 'Metformin 500 mg',
                'generic_name' => 'Metformin HCl',
                'brand_name' => 'Glucophage Generik',
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 30,
                'default_selling_price' => 1200,
                'is_prescription' => true,
                'batches' => [
                    ['batch_number' => 'BATCH-MET-01', 'expiry_date' => now()->addMonths(15)->toDateString(), 'received_date' => now()->subDays(18)->toDateString(), 'supplier' => 'SUP-APL', 'unit_cost' => 600, 'qty' => 150, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-ASMEF-500',
                'name' => 'Asam Mefenamat 500 mg',
                'generic_name' => 'Mefenamic Acid',
                'brand_name' => 'Ponstan Generik',
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 25,
                'default_selling_price' => 1500,
                'is_prescription' => true,
                'batches' => [
                    ['batch_number' => 'BATCH-ASM-01', 'expiry_date' => now()->addMonths(11)->toDateString(), 'received_date' => now()->subDays(15)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 800, 'qty' => 120, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-VITC-500',
                'name' => 'Vitamin C 500 mg',
                'generic_name' => 'Ascorbic Acid',
                'brand_name' => 'IPI Vit C',
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 20,
                'default_selling_price' => 1000,
                'is_prescription' => false,
                'batches' => [
                    ['batch_number' => 'BATCH-VITC-00', 'expiry_date' => now()->addMonths(6)->toDateString(), 'received_date' => now()->subMonths(3)->toDateString(), 'supplier' => 'SUP-ENSEVAL', 'unit_cost' => 450, 'qty' => 0, 'status' => 'depleted'],
                    ['batch_number' => 'BATCH-VITC-01', 'expiry_date' => now()->addMonths(16)->toDateString(), 'received_date' => now()->subDays(10)->toDateString(), 'supplier' => 'SUP-ENSEVAL', 'unit_cost' => 500, 'qty' => 120, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-ORALIT',
                'name' => 'Oralit 200 ml',
                'generic_name' => 'Oral Rehydration Salts',
                'brand_name' => 'Pharolit',
                'dosage_form' => 'Serbuk',
                'strength' => '4.1 g',
                'unit_code' => 'SCH',
                'minimum_stock' => 15,
                'default_selling_price' => 2000,
                'is_prescription' => false,
                'batches' => [
                    ['batch_number' => 'BATCH-ORL-01', 'expiry_date' => now()->addMonths(8)->toDateString(), 'received_date' => now()->subDays(22)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 1100, 'qty' => 60, 'status' => 'available'],
                    ['batch_number' => 'BATCH-ORL-NOED', 'expiry_date' => null, 'received_date' => now()->subDays(5)->toDateString(), 'supplier' => 'SUP-KF', 'unit_cost' => 1100, 'qty' => 40, 'status' => 'available'],
                ],
            ],
            [
                'medicine_code' => 'OBT-FE-TAB',
                'name' => 'Tablet Tambah Darah (Fe + Asam Folat)',
                'generic_name' => 'Ferrous Fumarate + Folic Acid',
                'brand_name' => 'Sangobion Generik',
                'dosage_form' => 'Tablet',
                'strength' => '60 mg / 400 mcg',
                'unit_code' => 'TAB',
                'minimum_stock' => 30,
                'default_selling_price' => 1500,
                'is_prescription' => false,
                'batches' => [
                    ['batch_number' => 'BATCH-FE-01', 'expiry_date' => now()->addMonths(13)->toDateString(), 'received_date' => now()->subDays(14)->toDateString(), 'supplier' => 'SUP-APL', 'unit_cost' => 700, 'qty' => 150, 'status' => 'available'],
                ],
            ],
        ];

        foreach ($medicines as $row) {
            $medicine = Medicine::query()->firstOrCreate(
                ['clinic_id' => $clinic->id, 'medicine_code' => $row['medicine_code']],
                [
                    'name' => $row['name'],
                    'generic_name' => $row['generic_name'],
                    'brand_name' => $row['brand_name'],
                    'dosage_form' => $row['dosage_form'],
                    'strength' => $row['strength'],
                    'base_unit_id' => $unitMap[$row['unit_code']],
                    'minimum_stock' => $row['minimum_stock'],
                    'default_selling_price' => $row['default_selling_price'],
                    'is_prescription' => $row['is_prescription'],
                    'is_active' => true,
                ],
            );

            foreach ($row['batches'] as $batchRow) {
                $this->seedBatch($clinic->id, $medicine->id, $supplierMap[$batchRow['supplier']] ?? null, $actorId, $batchRow);
            }
        }

        // Tambah batch FEFO kedua pada Paracetamol & Amoxicillin dari PharmacyMasterSeeder
        $pcm = Medicine::query()->where('clinic_id', $clinic->id)->where('medicine_code', 'OBT-PCM-500')->first();
        if ($pcm) {
            $this->seedBatch($clinic->id, $pcm->id, $supplierMap['SUP-KF'] ?? null, $actorId, [
                'batch_number' => 'BATCH-PCM-02',
                'expiry_date' => now()->addDays(35)->toDateString(),
                'received_date' => now()->subMonths(6)->toDateString(),
                'unit_cost' => 480,
                'qty' => 45,
                'status' => 'available',
            ]);
        }

        $amx = Medicine::query()->where('clinic_id', $clinic->id)->where('medicine_code', 'OBT-AMX-500')->first();
        if ($amx) {
            $this->seedBatch($clinic->id, $amx->id, $supplierMap['SUP-ENSEVAL'] ?? null, $actorId, [
                'batch_number' => 'BATCH-AMX-02',
                'expiry_date' => now()->addMonths(14)->toDateString(),
                'received_date' => now()->subDays(7)->toDateString(),
                'unit_cost' => 1150,
                'qty' => 120,
                'status' => 'available',
            ]);
        }
    }

    /** @return array<string, string> */
    private function seedSuppliers(Clinic $clinic): array
    {
        $suppliers = [
            [
                'supplier_code' => 'SUP-KF',
                'name' => 'PT Kimia Farma Trading & Distribution',
                'contact_name' => 'Bambang Suryadi',
                'phone' => '(021) 460-9910',
                'email' => 'order@kftd.local',
                'address' => 'Kawasan Industri Pulogadung, Jakarta Timur',
            ],
            [
                'supplier_code' => 'SUP-ENSEVAL',
                'name' => 'PT Enseval Putera Megatrading Tbk',
                'contact_name' => 'Dian Kusumawati',
                'phone' => '(021) 468-2242',
                'email' => 'sales@enseval.local',
                'address' => 'Jl. Pulo Lentut No. 10, Jakarta Timur',
            ],
            [
                'supplier_code' => 'SUP-APL',
                'name' => 'PT Anugerah Pharmindo Lestari',
                'contact_name' => 'Hendra Gunawan',
                'phone' => '(021) 529-0188',
                'email' => 'cs@apl.local',
                'address' => 'Jl. Jenderal Sudirman Kav. 28, Jakarta Selatan',
            ],
        ];

        $map = [];
        foreach ($suppliers as $row) {
            $existingId = DB::table('suppliers')
                ->where('clinic_id', $clinic->id)
                ->where('supplier_code', $row['supplier_code'])
                ->value('id');

            if ($existingId) {
                $map[$row['supplier_code']] = $existingId;

                continue;
            }

            $id = (string) Str::uuid();
            DB::table('suppliers')->insert([
                'id' => $id,
                'clinic_id' => $clinic->id,
                ...$row,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $map[$row['supplier_code']] = $id;
        }

        return $map;
    }

    /** @param array{batch_number: string, expiry_date: ?string, received_date: string, unit_cost: int|float, qty: int|float, status: string} $row */
    private function seedBatch(string $clinicId, string $medicineId, ?string $supplierId, ?string $actorId, array $row): void
    {
        $exists = MedicineBatch::query()
            ->where('clinic_id', $clinicId)
            ->where('medicine_id', $medicineId)
            ->where('batch_number', $row['batch_number'])
            ->exists();

        if ($exists) {
            return;
        }

        $batch = MedicineBatch::query()->create([
            'clinic_id' => $clinicId,
            'medicine_id' => $medicineId,
            'batch_number' => $row['batch_number'],
            'expiry_date' => $row['expiry_date'],
            'received_date' => $row['received_date'],
            'supplier_id' => $supplierId,
            'unit_cost' => $row['unit_cost'],
            'on_hand_quantity' => $row['qty'],
            'reserved_quantity' => 0,
            'status' => $row['status'],
        ]);

        if (! $actorId || $row['qty'] <= 0) {
            return;
        }

        StockMovement::query()->create([
            'clinic_id' => $clinicId,
            'medicine_id' => $medicineId,
            'medicine_batch_id' => $batch->id,
            'movement_type' => 'purchase_receipt',
            'quantity_delta' => $row['qty'],
            'quantity_after' => $row['qty'],
            'source_type' => 'seeder',
            'source_id' => $batch->id,
            'reason' => "Penerimaan awal batch {$row['batch_number']}",
            'performed_by' => $actorId,
            'occurred_at' => $row['received_date'].' 08:30:00',
        ]);
    }
}
