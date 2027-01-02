<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Modules\Billing\Services\CloudPaymentSyncService;
use Illuminate\Console\Command;

class SyncCloudPaymentsCommand extends Command
{
    protected $signature = 'payments:sync-cloud';

    protected $description = 'Menarik status pembayaran QRIS dari layanan cloud dan merekonsiliasi ke database lokal.';

    public function handle(CloudPaymentSyncService $syncService): int
    {
        $clinics = Clinic::query()->where('is_active', true)->get();

        foreach ($clinics as $clinic) {
            $summary = $syncService->syncClinic($clinic->id);
            $this->info(sprintf(
                '[%s] synced=%d skipped=%d needs_review=%d failed=%d',
                $clinic->clinic_code,
                $summary['synced'],
                $summary['skipped'],
                $summary['needs_review'],
                $summary['failed'],
            ));
        }

        return self::SUCCESS;
    }
}
