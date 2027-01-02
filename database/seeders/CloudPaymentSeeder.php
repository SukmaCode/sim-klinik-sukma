<?php

namespace Database\Seeders;

use App\Modules\Billing\Cloud\Models\CloudClinic;
use App\Modules\Billing\Cloud\Models\ServiceClient;
use Illuminate\Database\Seeder;

class CloudPaymentSeeder extends Seeder
{
    public function run(): void
    {
        $clinicCode = (string) config('services.cloud_payment.clinic_code', 'KLINIK-UTAMA');
        $apiKey = (string) config('services.cloud_payment.api_key', 'sk_clinic_local_dev_key_2026');

        $cloudClinic = CloudClinic::query()->firstOrCreate(
            ['clinic_code' => $clinicCode],
            [
                'display_name' => '[NAMA KLINIK]',
                'merchant_reference' => 'SIM-KLINIK-SANDBOX',
                'is_active' => true,
            ],
        );

        ServiceClient::query()->updateOrCreate(
            ['api_key_hash' => hash('sha256', $apiKey)],
            [
                'clinic_id' => $cloudClinic->id,
                'client_name' => 'Local Server Klinik Utama',
                'allowed_scopes' => ['payments:register', 'payments:sync', 'payments:ack'],
                'is_active' => true,
            ],
        );
    }
}
