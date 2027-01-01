<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PharmacyMasterSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $units = [
            ['unit_code' => 'TAB', 'unit_name' => 'Tablet'],
            ['unit_code' => 'KAP', 'unit_name' => 'Kapsul'],
            ['unit_code' => 'BTL', 'unit_name' => 'Botol'],
            ['unit_code' => 'STR', 'unit_name' => 'Strip'],
        ];

        $unitMap = [];
        foreach ($units as $row) {
            $unit = Unit::query()->firstOrCreate(
                ['clinic_id' => $clinic->id, 'unit_code' => $row['unit_code']],
                ['unit_name' => $row['unit_name'], 'is_active' => true],
            );
            $unitMap[$row['unit_code']] = $unit->id;
        }

        $actorId = DB::table('users')->where('clinic_id', $clinic->id)->value('id');

        $medicines = [
            [
                'medicine_code' => 'OBT-PCM-500',
                'name' => 'Paracetamol 500 mg',
                'generic_name' => 'Paracetamol',
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_code' => 'TAB',
                'minimum_stock' => 20,
                'default_selling_price' => 1000,
                'is_prescription' => false,
                'batch_number' => 'BATCH-PCM-01',
                'expiry_date' => now()->addMonths(12)->toDateString(),
                'unit_cost' => 500,
                'opening_qty' => 200,
            ],
            [
                'medicine_code' => 'OBT-AMX-500',
                'name' => 'Amoxicillin 500 mg',
                'generic_name' => 'Amoxicillin',
                'dosage_form' => 'Kapsul',
                'strength' => '500 mg',
                'unit_code' => 'KAP',
                'minimum_stock' => 15,
                'default_selling_price' => 2000,
                'is_prescription' => true,
                'batch_number' => 'BATCH-AMX-01',
                'expiry_date' => now()->addDays(60)->toDateString(),
                'unit_cost' => 1100,
                'opening_qty' => 100,
            ],
            [
                'medicine_code' => 'OBT-OBH-100',
                'name' => 'Sirup Batuk Hitam 100 ml',
                'generic_name' => 'Glycyrrhiza composita',
                'dosage_form' => 'Sirup',
                'strength' => '100 ml',
                'unit_code' => 'BTL',
                'minimum_stock' => 5,
                'default_selling_price' => 15000,
                'is_prescription' => false,
                'batch_number' => 'BATCH-OBH-01',
                'expiry_date' => now()->addMonths(9)->toDateString(),
                'unit_cost' => 9500,
                'opening_qty' => 30,
            ],
        ];

        foreach ($medicines as $row) {
            $medicine = Medicine::query()->firstOrCreate(
                ['clinic_id' => $clinic->id, 'medicine_code' => $row['medicine_code']],
                [
                    'name' => $row['name'],
                    'generic_name' => $row['generic_name'],
                    'dosage_form' => $row['dosage_form'],
                    'strength' => $row['strength'],
                    'base_unit_id' => $unitMap[$row['unit_code']],
                    'minimum_stock' => $row['minimum_stock'],
                    'default_selling_price' => $row['default_selling_price'],
                    'is_prescription' => $row['is_prescription'],
                    'is_active' => true,
                ],
            );

            $batchExists = MedicineBatch::query()
                ->where('clinic_id', $clinic->id)
                ->where('medicine_id', $medicine->id)
                ->where('batch_number', $row['batch_number'])
                ->exists();

            if (! $batchExists) {
                $batch = MedicineBatch::query()->create([
                    'clinic_id' => $clinic->id,
                    'medicine_id' => $medicine->id,
                    'batch_number' => $row['batch_number'],
                    'expiry_date' => $row['expiry_date'],
                    'received_date' => now()->toDateString(),
                    'unit_cost' => $row['unit_cost'],
                    'on_hand_quantity' => $row['opening_qty'],
                    'reserved_quantity' => 0,
                    'status' => 'available',
                ]);

                if ($actorId) {
                    StockMovement::query()->create([
                        'clinic_id' => $clinic->id,
                        'medicine_id' => $medicine->id,
                        'medicine_batch_id' => $batch->id,
                        'movement_type' => 'opening',
                        'quantity_delta' => $row['opening_qty'],
                        'quantity_after' => $row['opening_qty'],
                        'source_type' => 'seeder',
                        'source_id' => $batch->id,
                        'reason' => 'Saldo awal master farmasi',
                        'performed_by' => $actorId,
                        'occurred_at' => now(),
                    ]);
                }
            }
        }
    }
}
