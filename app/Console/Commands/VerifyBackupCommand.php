<?php

namespace App\Console\Commands;

use App\Modules\Clinic\Models\BackupLog;
use App\Modules\Clinic\Services\BackupService;
use Illuminate\Console\Command;

class VerifyBackupCommand extends Command
{
    protected $signature = 'backup:verify {backupId? : ID log backup (default: backup terbaru)} {--restore-test : Uji restore SQL ke skema sementara terisolasi}';

    protected $description = 'Memverifikasi integritas checksum, HMAC, dekripsi, dan opsional uji restore backup SQL.';

    public function handle(BackupService $backupService): int
    {
        $backupId = $this->argument('backupId');
        $restoreTest = (bool) $this->option('restore-test');

        $log = is_string($backupId) && $backupId !== ''
            ? BackupLog::query()->findOrFail($backupId)
            : BackupLog::query()->whereIn('status', ['succeeded', 'verified'])->orderByDesc('started_at')->first();

        if (! $log) {
            $this->warn('Belum ada backup yang tersedia untuk diverifikasi.');

            return self::FAILURE;
        }

        $stats = $backupService->verifyBackup($log, null, $restoreTest);
        $this->info(sprintf(
            'verified id=%s restore_tested=%s tables=%d clinics=%d files=%d elapsed_ms=%d',
            $log->id,
            $stats['restore_tested'] ? 'yes' : 'no',
            $stats['tables_restored'],
            $stats['clinics_count'],
            $stats['files_verified'],
            $stats['elapsed_ms'],
        ));

        return self::SUCCESS;
    }
}
