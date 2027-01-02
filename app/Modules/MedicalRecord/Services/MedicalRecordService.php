<?php

namespace App\Modules\MedicalRecord\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integration\Contracts\IntegrationOutbox;
use App\Modules\MedicalRecord\Models\ClinicalAction;
use App\Modules\MedicalRecord\Models\Diagnosis;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\MedicalRecord\Models\MedicalRecordAccessLog;
use App\Modules\MedicalRecord\Models\MedicalRecordAmendment;
use App\Modules\MedicalRecord\Models\VitalSign;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MedicalRecordService
{
    public function __construct(
        private readonly VisitGateway $visitGateway,
        private readonly AuditLogger $auditLogger,
        private readonly IntegrationOutbox $integrationOutbox,
    ) {}

    public function logRecordAccess(
        string $clinicId,
        string $medicalRecordId,
        string $patientId,
        User $actor,
        string $action,
        ?string $purpose = null,
        bool $granted = true,
        ?Request $request = null,
    ): MedicalRecordAccessLog {
        $req = $request ?? request();

        return MedicalRecordAccessLog::query()->create([
            'clinic_id' => $clinicId,
            'medical_record_id' => $medicalRecordId,
            'patient_id' => $patientId,
            'user_id' => $actor->id,
            'action' => $action,
            'purpose' => $purpose,
            'access_granted' => $granted,
            'ip_address' => $req?->ip(),
            'accessed_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function recordVitalSigns(User $actor, Visit $visit, array $data, ?Request $request = null): VitalSign
    {
        $this->assertTenant($actor, $visit->clinic_id);

        $weight = isset($data['weight_kg']) && $data['weight_kg'] !== '' ? (float) $data['weight_kg'] : null;
        $height = isset($data['height_cm']) && $data['height_cm'] !== '' ? (float) $data['height_cm'] : null;
        $bmi = ($weight !== null && $weight > 0 && $height !== null && $height > 0)
            ? round($weight / (($height / 100) ** 2), 2)
            : null;

        $vitals = VitalSign::query()->create([
            'clinic_id' => $actor->clinic_id,
            'visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'recorded_by' => $actor->id,
            'measured_at' => now(),
            'systolic_mmhg' => $this->nullableFloat($data['systolic_mmhg'] ?? null),
            'diastolic_mmhg' => $this->nullableFloat($data['diastolic_mmhg'] ?? null),
            'heart_rate_bpm' => $this->nullableFloat($data['heart_rate_bpm'] ?? null),
            'respiratory_rate' => $this->nullableFloat($data['respiratory_rate'] ?? null),
            'temperature_c' => $this->nullableFloat($data['temperature_c'] ?? null),
            'oxygen_saturation' => $this->nullableFloat($data['oxygen_saturation'] ?? null),
            'weight_kg' => $weight,
            'height_cm' => $height,
            'bmi' => $bmi,
            'pain_scale' => isset($data['pain_scale']) && $data['pain_scale'] !== '' ? (int) $data['pain_scale'] : null,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'medical_record',
            action: 'medical_record.vitals_recorded',
            recordType: 'vital_signs',
            recordId: $vitals->id,
            newValues: [
                'visit_id' => $visit->id,
                'systolic_mmhg' => $vitals->systolic_mmhg,
                'diastolic_mmhg' => $vitals->diastolic_mmhg,
                'temperature_c' => $vitals->temperature_c,
                'bmi' => $vitals->bmi,
            ],
            request: $request,
        );

        return $vitals;
    }

    /** @param array<string, mixed> $data */
    public function createDraftRecord(User $actor, Visit $visit, array $data, ?Request $request = null): MedicalRecord
    {
        $this->assertTenant($actor, $visit->clinic_id);

        $recordType = (string) ($data['record_type'] ?? 'doctor_note');
        $this->assertCanAuthorRecordType($actor, $recordType);

        return DB::transaction(function () use ($actor, $visit, $data, $recordType, $request): MedicalRecord {
            $record = MedicalRecord::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'record_type' => $recordType,
                'author_user_id' => $actor->id,
                'subjective' => $data['subjective'] ?? null,
                'objective' => $data['objective'] ?? null,
                'assessment' => $data['assessment'] ?? null,
                'plan' => $data['plan'] ?? null,
                'notes' => $data['notes'] ?? null,
                'structured_data' => [],
                'status' => 'draft',
                'recorded_at' => now(),
            ]);

            $this->syncDraftChildren($actor, $visit, $record, $data);

            $this->logRecordAccess(
                clinicId: $actor->clinic_id,
                medicalRecordId: $record->id,
                patientId: $visit->patient_id,
                actor: $actor,
                action: 'create',
                purpose: 'Pembuatan draft rekam medis',
                request: $request,
            );

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'medical_record',
                action: 'medical_record.created',
                recordType: 'medical_records',
                recordId: $record->id,
                newValues: ['visit_id' => $visit->id, 'record_type' => $record->record_type, 'status' => 'draft'],
                request: $request,
            );

            return $record;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateDraftRecord(User $actor, MedicalRecord $record, array $data, ?Request $request = null): MedicalRecord
    {
        $this->assertTenant($actor, $record->clinic_id);

        if ($record->status !== 'draft') {
            throw ValidationException::withMessages([
                'record' => 'Catatan RME yang sudah disahkan tidak dapat diubah. Gunakan fitur amendemen.',
            ]);
        }

        $this->assertCanAuthorRecordType($actor, $record->record_type);

        return DB::transaction(function () use ($actor, $record, $data, $request): MedicalRecord {
            $locked = MedicalRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'record' => 'Catatan RME yang sudah disahkan tidak dapat diubah. Gunakan fitur amendemen.',
                ]);
            }

            $visit = Visit::query()->where('clinic_id', $actor->clinic_id)->findOrFail($locked->visit_id);

            $locked->forceFill([
                'subjective' => $data['subjective'] ?? null,
                'objective' => $data['objective'] ?? null,
                'assessment' => $data['assessment'] ?? null,
                'plan' => $data['plan'] ?? null,
                'notes' => $data['notes'] ?? null,
            ])->save();

            if (array_key_exists('diagnoses', $data)) {
                Diagnosis::query()->where('medical_record_id', $locked->id)->delete();
            }
            if (array_key_exists('clinical_actions', $data)) {
                ClinicalAction::query()->where('medical_record_id', $locked->id)->delete();
            }
            $this->syncDraftChildren($actor, $visit, $locked, $data);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'medical_record',
                action: 'medical_record.updated',
                recordType: 'medical_records',
                recordId: $locked->id,
                newValues: ['status' => 'draft'],
                request: $request,
            );

            return $locked;
        });

        if ($signed->record_type === 'doctor_note') {
            try {
                $this->integrationOutbox->enqueueDoctorNoteSigned($actor->clinic_id, $signed->visit_id, $signed->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $signed;
    }

    public function signRecord(User $actor, MedicalRecord $record, ?Request $request = null): MedicalRecord
    {
        $this->assertTenant($actor, $record->clinic_id);

        $signed = DB::transaction(function () use ($actor, $record, $request): MedicalRecord {
            $locked = MedicalRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'record' => 'Hanya catatan berstatus draft yang dapat disahkan.',
                ]);
            }

            $locked->forceFill([
                'status' => 'signed',
                'signed_by' => $actor->id,
                'signed_at' => now(),
            ])->save();

            if ($locked->record_type === 'doctor_note') {
                $visit = Visit::query()->where('clinic_id', $actor->clinic_id)->findOrFail($locked->visit_id);
                $hasActivePrescription = DB::table('prescriptions')
                    ->where('clinic_id', $actor->clinic_id)
                    ->where('visit_id', $visit->id)
                    ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
                    ->exists();

                $hasActiveLabOrder = DB::table('lab_orders')
                    ->where('clinic_id', $actor->clinic_id)
                    ->where('visit_id', $visit->id)
                    ->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection'])
                    ->exists();

                $hasPendingFollowUp = $hasActivePrescription || $hasActiveLabOrder;
                $targetStatus = $hasPendingFollowUp ? 'follow_up_required' : 'ready_to_close';

                if (in_array($visit->status, ['registered', 'waiting'], true)) {
                    $visit = $this->visitGateway->transitionStatus($actor->clinic_id, $visit->id, 'in_service', $actor, 'Pemeriksaan dokter dimulai');
                }

                if ($visit->status === 'in_service') {
                    $this->visitGateway->transitionStatus($actor->clinic_id, $visit->id, $targetStatus, $actor, 'Catatan dokter (RME) telah disahkan');
                } elseif ($visit->status === 'ready_to_close' && $hasPendingFollowUp) {
                    $this->visitGateway->transitionStatus($actor->clinic_id, $visit->id, 'follow_up_required', $actor, 'Menunggu penyelesaian resep farmasi atau laboratorium');
                }
            }

            $this->logRecordAccess(
                clinicId: $actor->clinic_id,
                medicalRecordId: $locked->id,
                patientId: $locked->patient_id,
                actor: $actor,
                action: 'sign',
                purpose: 'Pengesahan catatan rekam medis',
                request: $request,
            );

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'medical_record',
                action: 'medical_record.signed',
                recordType: 'medical_records',
                recordId: $locked->id,
                oldValues: ['status' => 'draft'],
                newValues: ['status' => 'signed', 'signed_by' => $actor->id],
                request: $request,
            );

            return $locked;
        });

        if ($signed->record_type === 'doctor_note') {
            try {
                $this->integrationOutbox->enqueueDoctorNoteSigned($actor->clinic_id, $signed->visit_id, $signed->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $signed;
    }

    /** @param array<string, mixed> $data */
    public function amendRecord(User $actor, MedicalRecord $record, array $data, ?Request $request = null): MedicalRecordAmendment
    {
        $this->assertTenant($actor, $record->clinic_id);

        if ($record->status !== 'signed') {
            throw ValidationException::withMessages([
                'record' => 'Amendemen hanya dapat dibuat untuk catatan RME yang sudah disahkan.',
            ]);
        }

        return DB::transaction(function () use ($actor, $record, $data, $request): MedicalRecordAmendment {
            $locked = MedicalRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            $latestAmendment = MedicalRecordAmendment::query()
                ->where('medical_record_id', $locked->id)
                ->orderByDesc('version_number')
                ->first();

            $nextVersion = $latestAmendment ? ($latestAmendment->version_number + 1) : 2;
            $previousContent = $latestAmendment
                ? $latestAmendment->amended_content
                : $this->soapSnapshot($locked);

            $amendedContent = [
                'subjective' => $data['subjective'] ?? $previousContent['subjective'] ?? null,
                'objective' => $data['objective'] ?? $previousContent['objective'] ?? null,
                'assessment' => $data['assessment'] ?? $previousContent['assessment'] ?? null,
                'plan' => $data['plan'] ?? $previousContent['plan'] ?? null,
                'notes' => $data['notes'] ?? $previousContent['notes'] ?? null,
            ];

            $amendment = MedicalRecordAmendment::query()->create([
                'medical_record_id' => $locked->id,
                'version_number' => $nextVersion,
                'reason' => (string) $data['reason'],
                'previous_content' => $previousContent,
                'amended_content' => $amendedContent,
                'amended_by' => $actor->id,
                'amended_at' => now(),
            ]);

            $this->logRecordAccess(
                clinicId: $actor->clinic_id,
                medicalRecordId: $locked->id,
                patientId: $locked->patient_id,
                actor: $actor,
                action: 'amend',
                purpose: "Amendemen versi {$nextVersion}",
                request: $request,
            );

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'medical_record',
                action: 'medical_record.amended',
                recordType: 'medical_records',
                recordId: $locked->id,
                oldValues: $previousContent,
                newValues: ['version_number' => $nextVersion, ...$amendedContent],
                reason: (string) $data['reason'],
                request: $request,
            );

            return $amendment;
        });
    }

    /** @param array<string, mixed> $data */
    private function syncDraftChildren(User $actor, Visit $visit, MedicalRecord $record, array $data): void
    {
        foreach (($data['diagnoses'] ?? []) as $diag) {
            $name = trim((string) ($diag['diagnosis_name'] ?? ''));
            if ($name === '') {
                continue;
            }

            Diagnosis::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_id' => $visit->id,
                'medical_record_id' => $record->id,
                'diagnosis_code' => ! empty($diag['diagnosis_code']) ? strtoupper(trim((string) $diag['diagnosis_code'])) : null,
                'coding_system' => ! empty($diag['diagnosis_code']) ? ($diag['coding_system'] ?? 'ICD-10') : null,
                'diagnosis_name' => $name,
                'diagnosis_type' => $diag['diagnosis_type'] ?? 'primary',
                'notes' => $diag['notes'] ?? null,
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
            ]);
        }

        foreach (($data['clinical_actions'] ?? []) as $action) {
            $name = trim((string) ($action['action_name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $practitionerId = ! empty($action['performed_by']) ? (string) $action['performed_by'] : $visit->primary_practitioner_id;

            ClinicalAction::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_id' => $visit->id,
                'medical_record_id' => $record->id,
                'action_code' => ! empty($action['action_code']) ? (string) $action['action_code'] : null,
                'action_name' => $name,
                'performed_by' => $practitionerId,
                'performed_at' => now(),
                'notes' => $action['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            if (! empty($action['service_id'])) {
                $this->visitGateway->addVisitService(
                    visitId: $visit->id,
                    serviceId: (string) $action['service_id'],
                    actor: $actor,
                    practitionerId: $practitionerId,
                    quantity: 1,
                    notes: $action['notes'] ?? $name,
                );
            }
        }
    }

    /** @return array{subjective: ?string, objective: ?string, assessment: ?string, plan: ?string, notes: ?string} */
    private function soapSnapshot(MedicalRecord $record): array
    {
        return [
            'subjective' => $record->subjective,
            'objective' => $record->objective,
            'assessment' => $record->assessment,
            'plan' => $record->plan,
            'notes' => $record->notes,
        ];
    }

    private function assertCanAuthorRecordType(User $actor, string $recordType): void
    {
        if (! $actor->hasPermission('medical_records.sign') && $recordType !== 'nursing_assessment') {
            throw ValidationException::withMessages([
                'record_type' => 'Peran Anda hanya berwenang membuat catatan assessment awal keperawatan.',
            ]);
        }
    }

    private function assertTenant(User $actor, string $clinicId): void
    {
        if ($actor->clinic_id !== $clinicId) {
            abort(403, 'Catatan rekam medis berada di luar cakupan klinik Anda.');
        }
    }

    private function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}
