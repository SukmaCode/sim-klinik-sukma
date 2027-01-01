<?php

namespace Database\Seeders;

use App\Models\Clinic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClinicMasterSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $services = [
            [
                'service_code' => 'SRV-UMUM',
                'name' => 'Konsultasi Poli Umum',
                'category' => 'Konsultasi',
                'description' => 'Pemeriksaan dan konsultasi dokter umum rawat jalan.',
                'default_price' => 50000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-GIGI',
                'name' => 'Konsultasi Poli Gigi',
                'category' => 'Konsultasi',
                'description' => 'Pemeriksaan dan konsultasi dokter gigi rawat jalan.',
                'default_price' => 75000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-KIA',
                'name' => 'Pemeriksaan KIA / Kebidanan',
                'category' => 'Konsultasi',
                'description' => 'Layanan pemeriksaan kesehatan ibu dan anak rawat jalan.',
                'default_price' => 60000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-TIND-01',
                'name' => 'Tindakan Medis Ringan',
                'category' => 'Tindakan',
                'description' => 'Tindakan keperawatan atau medis dasar rawat jalan.',
                'default_price' => 40000,
                'is_billable' => true,
                'is_active' => true,
            ],
        ];

        foreach ($services as $service) {
            $exists = DB::table('service_catalog')
                ->where('clinic_id', $clinic->id)
                ->where('service_code', $service['service_code'])
                ->exists();

            if (! $exists) {
                DB::table('service_catalog')->insert([
                    'id' => (string) Str::uuid(),
                    'clinic_id' => $clinic->id,
                    ...$service,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $queueTypes = [
            ['code' => 'A', 'name' => 'Poli Umum', 'service_area' => 'Poli Umum', 'is_active' => true],
            ['code' => 'B', 'name' => 'Poli Gigi', 'service_area' => 'Poli Gigi', 'is_active' => true],
            ['code' => 'C', 'name' => 'KIA / Kebidanan', 'service_area' => 'KIA', 'is_active' => true],
        ];

        foreach ($queueTypes as $queueType) {
            $exists = DB::table('queue_types')
                ->where('clinic_id', $clinic->id)
                ->where('code', $queueType['code'])
                ->exists();

            if (! $exists) {
                DB::table('queue_types')->insert([
                    'id' => (string) Str::uuid(),
                    'clinic_id' => $clinic->id,
                    ...$queueType,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
