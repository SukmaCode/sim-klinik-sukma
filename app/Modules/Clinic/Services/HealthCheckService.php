<?php

namespace App\Modules\Clinic\Services;

use App\Modules\Clinic\Models\BackupLog;
use App\Modules\Clinic\Models\HealthCheckLog;
use App\Modules\Clinic\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HealthCheckService
{
    /** @return list<array{component: string, status: string, response_time_ms: int, details: array<string, mixed>, checked_at: string}> */
    public function runAndLog(string $clinicId): array
    {
        $checks = [
            $this->checkDatabase(),
            $this->checkStorage(),
            $this->checkQueue(),
            $this->checkCloudPayment($clinicId),
            $this->checkBackup($clinicId),
        ];

        $results = [];
        foreach ($checks as $check) {
            $log = HealthCheckLog::query()->create([
                'clinic_id' => $clinicId,
                'component' => $check['component'],
                'status' => $check['status'],
                'response_time_ms' => $check['response_time_ms'],
                'details' => $check['details'],
                'checked_at' => now(),
            ]);

            $results[] = [
                'component' => $log->component,
                'status' => $log->status,
                'response_time_ms' => $log->response_time_ms ?? 0,
                'details' => $log->details ?? [],
                'checked_at' => $log->checked_at->toIso8601String(),
            ];
        }

        return $results;
    }

    /** @return list<array{component: string, status: string, response_time_ms: ?int, details: array<string, mixed>, checked_at: string}> */
    public function latestLogs(string $clinicId, int $limit = 12): array
    {
        return HealthCheckLog::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('checked_at')
            ->limit($limit)
            ->get()
            ->map(fn (HealthCheckLog $log): array => [
                'component' => $log->component,
                'status' => $log->status,
                'response_time_ms' => $log->response_time_ms,
                'details' => $log->details ?? [],
                'checked_at' => $log->checked_at->toIso8601String(),
            ])
            ->all();
    }

    /** @return array{component: string, status: string, response_time_ms: int, details: array<string, mixed>} */
    private function checkDatabase(): array
    {
        $start = hrtime(true);
        try {
            DB::select('SELECT 1');
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'database',
                'status' => 'healthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Koneksi database MySQL lokal aktif.'],
            ];
        } catch (Throwable $e) {
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'database',
                'status' => 'unhealthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Gagal terhubung ke database lokal.', 'error' => $e->getMessage()],
            ];
        }
    }

    /** @return array{component: string, status: string, response_time_ms: int, details: array<string, mixed>} */
    private function checkStorage(): array
    {
        $start = hrtime(true);
        try {
            $probe = '.health-probe-'.uniqid();
            Storage::disk('local')->put($probe, 'ok');
            Storage::disk('local')->delete($probe);
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'storage',
                'status' => 'healthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Direktori penyimpanan privat dapat dibaca dan ditulis.'],
            ];
        } catch (Throwable $e) {
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'storage',
                'status' => 'unhealthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Penyimpanan lokal gagal ditulis.', 'error' => $e->getMessage()],
            ];
        }
    }

    /** @return array{component: string, status: string, response_time_ms: int, details: array<string, mixed>} */
    private function checkQueue(): array
    {
        $start = hrtime(true);
        try {
            $pending = DB::table('jobs')->count();
            $failed = DB::table('failed_jobs')->count();
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'queue',
                'status' => $failed > 0 ? 'degraded' : 'healthy',
                'response_time_ms' => $elapsed,
                'details' => [
                    'pending_jobs' => $pending,
                    'failed_jobs' => $failed,
                    'message' => $failed > 0
                        ? "Terdapat {$failed} pekerjaan antrean gagal yang perlu ditinjau."
                        : 'Antrean pekerjaan lokal berjalan normal.',
                ],
            ];
        } catch (Throwable $e) {
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'queue',
                'status' => 'unhealthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Tabel antrean lokal tidak dapat diakses.', 'error' => $e->getMessage()],
            ];
        }
    }

    /** @return array{component: string, status: string, response_time_ms: int, details: array<string, mixed>} */
    private function checkCloudPayment(string $clinicId): array
    {
        $start = hrtime(true);
        try {
            DB::connection('mysql_cloud')->select('SELECT 1');
            $pending = DB::table('payment_intents')
                ->where('clinic_id', $clinicId)
                ->whereIn('sync_status', ['pending', 'failed'])
                ->count();
            $needsReview = DB::table('payment_intents')
                ->where('clinic_id', $clinicId)
                ->where('sync_status', 'needs_review')
                ->count();
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            $status = $needsReview > 0 ? 'degraded' : 'healthy';

            return [
                'component' => 'cloud_payment',
                'status' => $status,
                'response_time_ms' => $elapsed,
                'details' => [
                    'pending_sync' => $pending,
                    'needs_review' => $needsReview,
                    'message' => $needsReview > 0
                        ? "Terdapat {$needsReview} transaksi QRIS yang memerlukan tinjauan manual."
                        : "Koneksi cloud pembayaran aktif ({$pending} intent menunggu sinkronisasi).",
                ],
            ];
        } catch (Throwable $e) {
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'cloud_payment',
                'status' => 'degraded',
                'response_time_ms' => $elapsed,
                'details' => [
                    'message' => 'Database cloud pembayaran tidak terjangkau. Operasional tetap berjalan dalam mode lokal (Tunai/Transfer).',
                    'error' => $e->getMessage(),
                ],
            ];
        }
    }

    /** @return array{component: string, status: string, response_time_ms: int, details: array<string, mixed>} */
    private function checkBackup(string $clinicId): array
    {
        $start = hrtime(true);
        try {
            $policyRow = SystemSetting::query()
                ->where('clinic_id', $clinicId)
                ->where('setting_key', 'backup.policy')
                ->first();
            $rpoMinutes = max(15, (int) ($policyRow?->setting_value['rpo_target_minutes'] ?? 60));

            $latest = BackupLog::query()
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['succeeded', 'verified'])
                ->orderByDesc('started_at')
                ->first();

            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            if (! $latest || ! $latest->started_at) {
                return [
                    'component' => 'backup',
                    'status' => 'degraded',
                    'response_time_ms' => $elapsed,
                    'details' => ['message' => 'Belum ada backup terenkripsi yang berhasil tercatat.'],
                ];
            }

            $ageMinutes = (int) round($latest->started_at->diffInMinutes(now()));
            $withinRpo = $ageMinutes <= $rpoMinutes;

            return [
                'component' => 'backup',
                'status' => $withinRpo ? 'healthy' : 'degraded',
                'response_time_ms' => $elapsed,
                'details' => [
                    'latest_status' => $latest->status,
                    'age_minutes' => $ageMinutes,
                    'rpo_target_minutes' => $rpoMinutes,
                    'message' => $withinRpo
                        ? "Backup terakhir {$ageMinutes} menit lalu (sesuai target RPO {$rpoMinutes} menit)."
                        : "Backup terakhir {$ageMinutes} menit lalu (melebihi target RPO {$rpoMinutes} menit).",
                ],
            ];
        } catch (Throwable $e) {
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'component' => 'backup',
                'status' => 'unhealthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Gagal membaca status backup.', 'error' => $e->getMessage()],
            ];
        }
    }
}
