<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Modules\Clinic\Services\BackupService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'backup:run {--type=full : Tipe backup (full, database, files)} {--verify : Verifikasi checksum & dekripsi setelah selesai}';

    protected $description = 'Membuat backup lokal terenkripsi (AES-256-CBC + HMAC-SHA256) untuk database dan dokumen pasien.';

    public function handle(BackupService $backupService): int
    {
        $type = (string) $this->option('type');
        $verify = (bool) $this->option('verify');
        $clinics = Clinic::query()->where('is_active', true)->get();

        foreach ($clinics as $clinic) {
            $log = $backupService->createEncryptedBackup($clinic->id, $type);
            $this->info("[{$clinic->clinic_code}] backup={$log->storage_location} size={$log->size_bytes} checksum=".substr((string) $log->checksum, 0, 12));

            if ($verify) {
                $stats = $backupService->verifyBackup($log, null, false);
                $this->info("[{$clinic->clinic_code}] verified files={$stats['files_verified']} sql_bytes={$stats['sql_bytes']} ({$stats['elapsed_ms']} ms)");
            }
        }

        return self::SUCCESS;
    }
}
