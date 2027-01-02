<?php

namespace App\Modules\Integration\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integration\Contracts\IntegrationOutbox;
use App\Modules\Integration\Models\IntegrationLog;
use App\Modules\Integration\Models\OutboxEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class OutboxService implements IntegrationOutbox
{
    public function __construct(
        private readonly IntegrationConfigService $configService,
        private readonly BpjsFktpAdapter $bpjsAdapter,
        private readonly SatusehatFhirAdapter $satusehatAdapter,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function enqueueVisitRegistered(string $clinicId, string $visitId): void
    {
        $antrolConfig = $this->configService->activeConfig($clinicId, 'bpjs_antrol');
        if (! $antrolConfig) {
            return;
        }

        $visit = DB::table('visits')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.clinic_id', $clinicId)
            ->where('visits.id', $visitId)
            ->first([
                'visits.id',
                'visits.visit_number',
                'visits.payment_guarantee',
                'visits.registered_at',
                'patients.patient_number',
            ]);

        if (! $visit || stripos((string) $visit->payment_guarantee, 'bpjs') === false) {
            return;
        }

        $queue = DB::table('queue_entries')
            ->join('queue_types', 'queue_types.id', '=', 'queue_entries.queue_type_id')
            ->where('queue_entries.visit_id', $visitId)
            ->first(['queue_entries.display_number', 'queue_entries.queue_number', 'queue_entries.queue_date', 'queue_types.code as poli_code']);

        OutboxEvent::query()->firstOrCreate(
            [
                'clinic_id' => $clinicId,
                'event_key' => "bpjs_antrol:visit:{$visitId}",
            ],
            [
                'aggregate_type' => 'visit',
                'aggregate_id' => $visitId,
                'event_type' => 'bpjs_antrol.queue_registered',
                'payload' => [
                    'visit_number' => $visit->visit_number,
                    'patient_number' => $visit->patient_number,
                    'kode_poli' => $queue?->poli_code ?? 'UMU',
                    'tanggal_periksa' => $queue?->queue_date ?? now()->toDateString(),
                    'nomor_antrean' => $queue?->display_number ?? '-',
                    'angka_antrean' => (int) ($queue?->queue_number ?? 1),
                    'kode_ppk' => $antrolConfig->settings['ppk_code'] ?? null,
                ],
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
            ],
        );
    }

    public function enqueueDoctorNoteSigned(string $clinicId, string $visitId, string $medicalRecordId): void
    {
        $satusehatConfig = $this->configService->activeConfig($clinicId, 'satusehat');
        $pcareConfig = $this->configService->activeConfig($clinicId, 'bpjs_pcare');

        if (! $satusehatConfig && ! $pcareConfig) {
            return;
        }

        $visit = DB::table('visits')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.clinic_id', $clinicId)
            ->where('visits.id', $visitId)
            ->first([
                'visits.id',
                'visits.visit_number',
                'visits.payment_guarantee',
                'visits.registered_at',
                'patients.patient_number',
                'patients.full_name as patient_name',
            ]);

        $record = DB::table('medical_records')
            ->where('clinic_id', $clinicId)
            ->where('id', $medicalRecordId)
            ->first(['id', 'record_type', 'assessment', 'plan', 'signed_at']);

        if (! $visit || ! $record || $record->record_type !== 'doctor_note') {
            return;
        }

        $diagnoses = DB::table('diagnoses')
            ->where('medical_record_id', $medicalRecordId)
            ->get(['id', 'diagnosis_code', 'diagnosis_name', 'diagnosis_type'])
            ->map(fn ($row): array => (array) $row)
            ->all();

        if ($satusehatConfig) {
            $bundle = $this->satusehatAdapter->buildEncounterBundle(
                (array) $visit,
                (array) $record,
                $diagnoses,
                $satusehatConfig->settings ?? [],
            );

            OutboxEvent::query()->firstOrCreate(
                [
                    'clinic_id' => $clinicId,
                    'event_key' => "satusehat:rme:{$medicalRecordId}",
                ],
                [
                    'aggregate_type' => 'medical_record',
                    'aggregate_id' => $medicalRecordId,
                    'event_type' => 'satusehat.encounter_recorded',
                    'payload' => $bundle,
                    'status' => 'pending',
                    'attempts' => 0,
                    'available_at' => now(),
                ],
            );
        }

        if ($pcareConfig && stripos((string) $visit->payment_guarantee, 'bpjs') !== false) {
            $vitals = DB::table('vital_signs')
                ->where('visit_id', $visitId)
                ->orderByDesc('measured_at')
                ->first(['systolic_mmhg', 'diastolic_mmhg', 'heart_rate_bpm', 'respiratory_rate', 'temperature_c', 'weight_kg', 'height_cm']);

            $primaryDiag = collect($diagnoses)->firstWhere('diagnosis_type', 'primary') ?? ($diagnoses[0] ?? null);

            OutboxEvent::query()->firstOrCreate(
                [
                    'clinic_id' => $clinicId,
                    'event_key' => "bpjs_pcare:rme:{$medicalRecordId}",
                ],
                [
                    'aggregate_type' => 'medical_record',
                    'aggregate_id' => $medicalRecordId,
                    'event_type' => 'bpjs_pcare.visit_reported',
                    'payload' => [
                        'visit_number' => $visit->visit_number,
                        'patient_number' => $visit->patient_number,
                        'kode_ppk' => $pcareConfig->settings['ppk_code'] ?? null,
                        'kd_diag1' => $primaryDiag['diagnosis_code'] ?? null,
                        'keluhan' => $record->assessment,
                        'terapi' => $record->plan,
                        'sistole' => $vitals?->systolic_mmhg,
                        'diastole' => $vitals?->diastolic_mmhg,
                        'berat_badan' => $vitals?->weight_kg,
                        'tinggi_badan' => $vitals?->height_cm,
                        'suhu' => $vitals?->temperature_c,
                    ],
                    'status' => 'pending',
                    'attempts' => 0,
                    'available_at' => now(),
                ],
            );
        }
    }

    /** @return array{published: int, failed: int, needs_review: int, skipped: int} */
    public function dispatchPending(string $clinicId, int $limit = 25): array
    {
        $summary = [
            'published' => 0,
            'failed' => 0,
            'needs_review' => 0,
            'skipped' => 0,
        ];

        $events = OutboxEvent::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('status', ['pending', 'failed'])
            ->where('available_at', '<=', now())
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        foreach ($events as $event) {
            $provider = explode('.', (string) $event->event_type, 2)[0] ?? '';
            $config = $this->configService->activeConfig($clinicId, $provider);

            if (! $config) {
                $summary['skipped']++;

                continue;
            }

            $event->forceFill(['status' => 'processing'])->save();

            $log = IntegrationLog::query()->create([
                'clinic_id' => $clinicId,
                'provider' => $provider,
                'direction' => 'outbound',
                'operation' => $event->event_type,
                'status' => 'started',
                'request_id' => (string) Str::uuid(),
                'request_metadata' => [
                    'event_key' => $event->event_key,
                    'aggregate_type' => $event->aggregate_type,
                    'aggregate_id' => $event->aggregate_id,
                ],
                'response_metadata' => [],
                'started_at' => now(),
            ]);

            try {
                $credentials = $this->configService->decryptCredentials($config);
                $result = $provider === 'satusehat'
                    ? $this->satusehatAdapter->dispatchEvent($config, $credentials, $event)
                    : $this->bpjsAdapter->dispatchEvent($config, $credentials, $event);

                $attempts = $event->attempts + 1;

                if ($result['ok']) {
                    $event->forceFill([
                        'status' => 'published',
                        'attempts' => $attempts,
                        'published_at' => now(),
                        'last_error' => null,
                    ])->save();

                    $log->forceFill([
                        'status' => 'succeeded',
                        'external_reference' => $result['external_reference'],
                        'response_code' => $result['response_code'],
                        'response_metadata' => $result['response_metadata'],
                        'finished_at' => now(),
                    ])->save();

                    $summary['published']++;
                } else {
                    $nextStatus = $attempts >= 5 ? 'needs_review' : 'failed';
                    $event->forceFill([
                        'status' => $nextStatus,
                        'attempts' => $attempts,
                        'available_at' => now()->addMinutes(2 ** max(0, $attempts - 1)),
                        'last_error' => $result['message'],
                    ])->save();

                    $log->forceFill([
                        'status' => 'failed',
                        'response_code' => $result['response_code'],
                        'error_message' => $result['message'],
                        'response_metadata' => $result['response_metadata'],
                        'finished_at' => now(),
                    ])->save();

                    $summary[$nextStatus]++;
                }
            } catch (Throwable $e) {
                $attempts = $event->attempts + 1;
                $nextStatus = $attempts >= 5 ? 'needs_review' : 'failed';

                $event->forceFill([
                    'status' => $nextStatus,
                    'attempts' => $attempts,
                    'available_at' => now()->addMinutes(2 ** max(0, $attempts - 1)),
                    'last_error' => $e->getMessage(),
                ])->save();

                $log->forceFill([
                    'status' => 'failed',
                    'response_code' => 'EXCEPTION',
                    'error_message' => $e->getMessage(),
                    'finished_at' => now(),
                ])->save();

                $summary[$nextStatus]++;
            }
        }

        return $summary;
    }

    public function retryEvent(User $actor, OutboxEvent $event, ?Request $request = null): OutboxEvent
    {
        if ($event->clinic_id !== $actor->clinic_id) {
            abort(403, 'Event outbox berada di luar cakupan klinik Anda.');
        }

        $event->forceFill([
            'status' => 'pending',
            'available_at' => now(),
            'last_error' => null,
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'integration',
            action: 'integration.outbox_retried',
            recordType: 'outbox_events',
            recordId: $event->id,
            newValues: ['event_key' => $event->event_key, 'status' => 'pending'],
            request: $request,
        );

        return $event->fresh();
    }
}
