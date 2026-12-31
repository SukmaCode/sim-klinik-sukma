<?php

namespace Database\Seeders;

use App\Models\Clinic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InitialClinicSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->firstOrCreate(
            ['clinic_code' => 'KLINIK-UTAMA'],
            [
                'name' => '[NAMA KLINIK]',
                'legal_name' => null,
                'address' => null,
                'phone' => null,
                'email' => null,
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'is_active' => true,
            ],
        );

        $methods = [
            [
                'code' => 'CASH',
                'name' => 'Tunai',
                'method_type' => 'cash',
                'requires_gateway' => false,
                'is_active' => true,
            ],
            [
                'code' => 'TRANSFER',
                'name' => 'Transfer Bank',
                'method_type' => 'bank_transfer',
                'requires_gateway' => false,
                'is_active' => true,
            ],
            [
                'code' => 'QRIS',
                'name' => 'QRIS Dinamis (Fase 3)',
                'method_type' => 'qris',
                'requires_gateway' => true,
                'is_active' => false,
            ],
        ];

        foreach ($methods as $method) {
            $exists = DB::table('payment_methods')
                ->where('clinic_id', $clinic->id)
                ->where('code', $method['code'])
                ->exists();

            if (! $exists) {
                DB::table('payment_methods')->insert([
                    'id' => (string) Str::uuid(),
                    'clinic_id' => $clinic->id,
                    ...$method,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
