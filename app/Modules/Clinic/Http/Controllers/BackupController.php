<?php

namespace App\Modules\Clinic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Models\BackupLog;
use App\Modules\Clinic\Services\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function __construct(
        private readonly BackupService $backupService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $policy = $this->backupService->getPolicy($clinicId);

        $logs = BackupLog::query()
            ->where('clinic_id', $clinicId)
            ->with('triggeredBy:id,name')
            ->orderByDesc('started_at')
            ->limit(30)
            ->get()
            ->map(fn (BackupLog $log): array => [
                'id' => $log->id,
                'backup_type' => $log->backup_type,
                'storage_location' => $log->storage_location,
                'status' => $log->status,
                'size_bytes' => $log->size_bytes,
                'checksum' => $log->checksum,
                'started_at' => $log->started_at?->toIso8601String(),
                'finished_at' => $log->finished_at?->toIso8601String(),
                'verified_at' => $log->verified_at?->toIso8601String(),
                'error_message' => $log->error_message,
                'triggered_by_name' => $log->triggeredBy?->name ?? 'Penjadwal Otomatis',
            ])
            ->values();

        $latestSuccessful = BackupLog::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('status', ['succeeded', 'verified'])
            ->orderByDesc('started_at')
            ->first();

        $verifiedCount = BackupLog::query()
            ->where('clinic_id', $clinicId)
            ->where('status', 'verified')
            ->count();

        return Inertia::render('Clinic::BackupsIndex', [
            'policy' => $policy,
            'backupLogs' => $logs,
            'summary' => [
                'latest_at' => $latestSuccessful?->started_at?->toIso8601String(),
                'latest_status' => $latestSuccessful?->status,
                'verified_count' => $verifiedCount,
                'rpo_target_minutes' => $policy['rpo_target_minutes'],
                'rto_target_minutes' => $policy['rto_target_minutes'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup_type' => ['required', 'string', Rule::in(['full', 'database', 'files'])],
            'auto_verify' => ['nullable', 'boolean'],
        ]);

        $log = $this->backupService->createEncryptedBackup(
            clinicId: $request->user()->clinic_id,
            backupType: (string) $validated['backup_type'],
            actor: $request->user(),
            request: $request,
        );

        $message = "Backup terenkripsi ({$log->backup_type}) berhasil dibuat.";
        if ($request->boolean('auto_verify')) {
            $stats = $this->backupService->verifyBackup($log, $request->user(), false, $request);
            $message .= " Integritas terverifikasi ({$stats['files_verified']} berkas).";
        }

        return redirect()->route('clinic.backups.index')->with('success', $message);
    }

    public function verify(Request $request, BackupLog $backupLog): RedirectResponse
    {
        if ($backupLog->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Log backup berada di luar cakupan klinik Anda.');
        }

        $stats = $this->backupService->verifyBackup(
            log: $backupLog,
            actor: $request->user(),
            runSandboxSqlRestore: $request->boolean('restore_test', true),
            request: $request,
        );

        $detail = $stats['restore_tested']
            ? "Uji restore sukses: {$stats['tables_restored']} tabel, {$stats['clinics_count']} klinik, {$stats['files_verified']} berkas ({$stats['elapsed_ms']} ms)."
            : "Integritas checksum & dekripsi valid ({$stats['files_verified']} berkas, {$stats['elapsed_ms']} ms).";

        return redirect()->route('clinic.backups.index')
            ->with('success', "Backup berhasil diverifikasi. {$detail}");
    }

    public function download(Request $request, BackupLog $backupLog): BinaryFileResponse
    {
        if ($backupLog->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Log backup berada di luar cakupan klinik Anda.');
        }

        $path = $this->backupService->resolveDownloadPath($backupLog);

        $this->auditLogger->logActivity(
            clinicId: $backupLog->clinic_id,
            actorUserId: $request->user()->id,
            module: 'clinic',
            action: 'backup.downloaded',
            recordType: 'backup_logs',
            recordId: $backupLog->id,
            newValues: ['file' => basename($path)],
            request: $request,
        );

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'schedule_enabled' => ['required', 'boolean'],
            'retention_days' => ['required', 'integer', 'min:3', 'max:365'],
            'rpo_target_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'rto_target_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'offsite_copy_path' => ['nullable', 'string', 'max:500'],
        ]);

        $this->backupService->updatePolicy($request->user(), $validated, $request);

        return redirect()->route('clinic.backups.index')
            ->with('success', 'Kebijakan backup & target RPO/RTO berhasil diperbarui.');
    }
}
