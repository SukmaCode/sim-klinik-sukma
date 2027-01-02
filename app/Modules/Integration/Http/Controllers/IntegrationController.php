<?php

namespace App\Modules\Integration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Integration\Models\IntegrationConfig;
use App\Modules\Integration\Models\IntegrationLog;
use App\Modules\Integration\Models\OutboxEvent;
use App\Modules\Integration\Services\IntegrationConfigService;
use App\Modules\Integration\Services\OutboxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function __construct(
        private readonly IntegrationConfigService $configService,
        private readonly OutboxService $outboxService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;

        $counts = OutboxEvent::query()
            ->where('clinic_id', $clinicId)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $outboxEvents = OutboxEvent::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (OutboxEvent $e): array => [
                'id' => $e->id,
                'event_key' => $e->event_key,
                'event_type' => $e->event_type,
                'aggregate_type' => $e->aggregate_type,
                'status' => $e->status,
                'attempts' => $e->attempts,
                'last_error' => $e->last_error,
                'published_at' => $e->published_at?->toIso8601String(),
                'created_at' => $e->created_at?->toIso8601String(),
            ])
            ->values();

        $logs = IntegrationLog::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('started_at')
            ->limit(50)
            ->get()
            ->map(fn (IntegrationLog $log): array => [
                'id' => $log->id,
                'provider' => $log->provider,
                'direction' => $log->direction,
                'operation' => $log->operation,
                'external_reference' => $log->external_reference,
                'status' => $log->status,
                'response_code' => $log->response_code,
                'error_message' => $log->error_message,
                'started_at' => $log->started_at?->toIso8601String(),
                'finished_at' => $log->finished_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Integration::IntegrationsIndex', [
            'providers' => $this->configService->listForClinic($clinicId),
            'outboxSummary' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'published' => (int) ($counts['published'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
                'needs_review' => (int) ($counts['needs_review'] ?? 0),
            ],
            'outboxEvents' => $outboxEvents,
            'integrationLogs' => $logs,
        ]);
    }

    public function saveConfig(Request $request, string $provider): RedirectResponse
    {
        $validated = $request->validate([
            'environment' => ['required', 'string', Rule::in(['sandbox', 'production'])],
            'is_enabled' => ['required', 'boolean'],
            'sandbox_simulator' => ['required', 'boolean'],
            'base_url' => ['nullable', 'string', 'max:255'],
            'auth_url' => ['nullable', 'string', 'max:255'],
            'ppk_code' => ['nullable', 'string', 'max:60'],
            'kd_aplikasi' => ['nullable', 'string', 'max:20'],
            'organization_id' => ['nullable', 'string', 'max:120'],
            'location_id' => ['nullable', 'string', 'max:120'],
            'cons_id' => ['nullable', 'string', 'max:120'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'user_key' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $this->configService->upsertConfig($request->user(), $provider, $validated, $request);

        return redirect()->route('integrations.index')
            ->with('success', "Konfigurasi integrasi {$provider} berhasil disimpan secara terenkripsi.");
    }

    public function testConnection(Request $request, IntegrationConfig $integrationConfig): RedirectResponse
    {
        $log = $this->configService->testConnection($request->user(), $integrationConfig, $request);

        if ($log->status === 'succeeded') {
            return redirect()->route('integrations.index')
                ->with('success', "Uji koneksi {$integrationConfig->provider} berhasil (kode {$log->response_code}).");
        }

        return redirect()->route('integrations.index')
            ->with('error', "Uji koneksi {$integrationConfig->provider} gagal: {$log->error_message}");
    }

    public function dispatchOutbox(Request $request): RedirectResponse
    {
        $summary = $this->outboxService->dispatchPending($request->user()->clinic_id);

        return redirect()->route('integrations.index', ['tab' => 'outbox'])
            ->with('success', "Outbox diproses: {$summary['published']} terkirim, {$summary['failed']} gagal, {$summary['needs_review']} perlu tinjauan, {$summary['skipped']} dilewati.");
    }

    public function retryOutbox(Request $request, OutboxEvent $outboxEvent): RedirectResponse
    {
        $this->outboxService->retryEvent($request->user(), $outboxEvent, $request);

        return redirect()->route('integrations.index', ['tab' => 'outbox'])
            ->with('success', "Event {$outboxEvent->event_key} dijadwalkan ulang ke antrean pending.");
    }
}
