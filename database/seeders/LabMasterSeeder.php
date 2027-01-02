<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Modules\Laboratory\Models\LabTest;
use Illuminate\Database\Seeder;

class LabMasterSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $tests = [
            [
                'test_code' => 'LAB-DL',
                'name' => 'Darah Lengkap (Hematologi)',
                'specimen_type' => 'Darah EDTA',
                'default_unit' => 'g/dL',
                'reference_range' => 'Hb 12.0 - 16.0 g/dL',
                'default_price' => 65000,
            ],
            [
                'test_code' => 'LAB-GDS',
                'name' => 'Gula Darah Sewaktu (GDS)',
                'specimen_type' => 'Darah Kapiler / Vena',
                'default_unit' => 'mg/dL',
                'reference_range' => '70 - 140 mg/dL',
                'default_price' => 25000,
            ],
            [
                'test_code' => 'LAB-AU',
                'name' => 'Asam Urat',
                'specimen_type' => 'Serum / Darah Kapiler',
                'default_unit' => 'mg/dL',
                'reference_range' => '3.4 - 7.0 mg/dL',
                'default_price' => 30000,
            ],
            [
                'test_code' => 'LAB-KOL',
                'name' => 'Kolesterol Total',
                'specimen_type' => 'Serum / Darah Kapiler',
                'default_unit' => 'mg/dL',
                'reference_range' => '< 200 mg/dL',
                'default_price' => 35000,
            ],
            [
                'test_code' => 'LAB-UL',
                'name' => 'Urinalisis Lengkap',
                'specimen_type' => 'Urine Sewaktu',
                'default_unit' => '-',
                'reference_range' => 'Negatif / Normal',
                'default_price' => 40000,
            ],
        ];

        foreach ($tests as $row) {
            LabTest::query()->firstOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'test_code' => $row['test_code'],
                ],
                [
                    'name' => $row['name'],
                    'specimen_type' => $row['specimen_type'],
                    'default_unit' => $row['default_unit'],
                    'reference_range' => $row['reference_range'],
                    'default_price' => $row['default_price'],
                    'is_active' => true,
                ],
            );
        }
    }
}
