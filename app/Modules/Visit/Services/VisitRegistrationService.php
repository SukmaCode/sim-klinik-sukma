<?php

namespace App\Modules\Visit\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Integration\Contracts\IntegrationOutbox;
use App\Modules\Patient\Contracts\PatientSummaryQuery;
use App\Modules\Visit\Events\QueueUpdated;
use App\Modules\Visit\Models\QueueCall;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use App\Modules\Visit\Models\VisitService;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisitRegistrationService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly PatientSummaryQuery $patientQuery,
        private readonly ClinicCatalogQuery $catalogQuery,
        private readonly AuditLogger $auditLogger,
        private readonly IntegrationOutbox $integrationOutbox,
    ) {}

    /** @param array<string, mixed> $data */
    public function registerOutpatientVisit(User $actor, array $data, Request $request): Visit
    {
        $patient = $this->patientQuery->findSummary($actor->clinic_id, (string) $data['patient_id']);
        if (! $patient || $patient['status'] === 'merged') {
            throw ValidationException::withMessages([
                'patient_id' => 'Pasien tidak ditemukan atau sudah digabungkan.',
            ]);
        }

        $queueType = QueueType::query()
            ->where('clinic_id', $actor->clinic_id)
            ->where('id', $data['queue_type_id'])
            ->where('is_active', true)
            ->first();

        if (! $queueType) {
            throw ValidationException::withMessages([
                'queue_type_id' => 'Jenis layanan antrean tidak aktif atau tidak ditemukan.',
            ]);
        }

        $service = null;
        if (! empty($data['service_id'])) {
            $service = $this->catalogQuery->findActiveService($actor->clinic_id, (string) $data['service_id']);
            if (! $service) {
                throw ValidationException::withMessages([
                    'service_id' => 'Layanan awal yang dipilih tidak ditemukan.',
                ]);
            }
        }

        $visit = DB::transaction(function () use ($actor, $data, $patient, $queueType, $service, $request): Visit {
            $today = now()->toDateString();
            $visitPrefix = 'VIS-'.now()->format('Ymd').'-';
            $visitNumber = $this->numberGenerator->next('visits', 'visit_number', $actor->clinic_id, $visitPrefix, 4);

            $visit = Visit::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_number' => $visitNumber,
                'patient_id' => $patient['id'],
                'primary_practitioner_id' => $data['primary_practitioner_id'] ?? null,
                'visit_type' => 'outpatient',
                'registration_type' => $data['registration_type'] ?? 'walk_in',
                'payment_guarantee' => $data['payment_guarantee'] ?? 'Umum',
                'chief_complaint' => $this->nullable($data['chief_complaint'] ?? null),
                'status' => 'waiting',
                'registered_at' => now(),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($service !== null) {
                VisitService::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'visit_id' => $visit->id,
                    'service_id' => $service['id'],
                    'performed_by' => $data['primary_practitioner_id'] ?? null,
                    'quantity' => 1,
                    'unit_price' => $service['default_price'],
                    'discount_amount' => 0,
                    'line_total' => $service['default_price'],
                    'status' => 'ordered',
                    'created_by' => $actor->id,
                ]);
            }

            $lastNumber = QueueEntry::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where('queue_type_id', $queueType->id)
                ->whereDate('queue_date', $today)
                ->lockForUpdate()
                ->max('queue_number');

            $nextQueueNumber = ((int) $lastNumber) + 1;
            $displayNumber = strtoupper($queueType->code).'-'.str_pad((string) $nextQueueNumber, 2, '0', STR_PAD_LEFT);

            QueueEntry::query()->create([
                'clinic_id' => $actor->clinic_id,
                'queue_type_id' => $queueType->id,
                'visit_id' => $visit->id,
                'queue_date' => $today,
                'queue_number' => $nextQueueNumber,
                'display_number' => $displayNumber,
                'priority_level' => (int) ($data['priority_level'] ?? 0),
                'status' => 'waiting',
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'visit',
                action: 'visit.registered',
                recordType: 'visits',
                recordId: $visit->id,
                newValues: [
                    'visit_number' => $visit->visit_number,
                    'patient_number' => $patient['patient_number'],
                    'queue_display' => $displayNumber,
                    'payment_guarantee' => $visit->payment_guarantee,
                ],
                request: $request,
            );

            return $visit->load(['queueEntries.queueType', 'services']);
        });

        $entry = $visit->queueEntries->first();
        if ($entry) {
            try {
                event(new QueueUpdated(
                    clinicId: $actor->clinic_id,
                    displayNumber: $entry->display_number,
                    queueTypeName: $queueType->name,
                    status: $entry->status,
                    patientInitials: QueueUpdated::initialsFromName($patient['full_name']),
                    calledAt: null,
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        try {
            $this->integrationOutbox->enqueueVisitRegistered($actor->clinic_id, $visit->id);
        } catch (\Throwable $e) {
            report($e);
        }

        return $visit;
    }

    public function cancelVisit(User $actor, Visit $visit, string $reason, Request $request): Visit
    {
        if ($actor->clinic_id !== $visit->clinic_id) {
            abort(403, 'Kunjungan berada di luar cakupan klinik Anda.');
        }

        if (in_array($visit->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'reason' => 'Kunjungan yang sudah selesai atau dibatalkan tidak dapat dibatalkan ulang.',
            ]);
        }

        return DB::transaction(function () use ($actor, $visit, $reason, $request): Visit {
            $oldStatus = $visit->status;

            $visit->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            $activeEntries = QueueEntry::query()
                ->where('visit_id', $visit->id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->get();

            foreach ($activeEntries as $entry) {
                $prevQueueStatus = $entry->status;
                $entry->forceFill(['status' => 'cancelled'])->save();

                QueueCall::query()->create([
                    'queue_entry_id' => $entry->id,
                    'called_by' => $actor->id,
                    'call_type' => 'cancel',
                    'previous_status' => $prevQueueStatus,
                    'new_status' => 'cancelled',
                    'notes' => $reason,
                ]);
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'visit',
                action: 'visit.cancelled',
                recordType: 'visits',
                recordId: $visit->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'cancelled'],
                reason: $reason,
                request: $request,
            );

            return $visit;
        });
    }

    private function nullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
