<?php

namespace App\Modules\Clinic\Services;

use App\Modules\Clinic\Models\HealthCheckLog;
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
}
