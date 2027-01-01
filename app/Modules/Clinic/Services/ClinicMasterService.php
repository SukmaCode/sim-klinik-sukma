<?php

namespace App\Modules\Clinic\Services;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Models\DoctorSchedule;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ScheduleException;
use App\Modules\Clinic\Models\ServiceCatalog;
use Illuminate\Http\Request;

class ClinicMasterService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function updateProfile(User $actor, Clinic $clinic, array $data, Request $request): Clinic
    {
        if ($actor->clinic_id !== $clinic->id) {
            abort(403, 'Profil klinik di luar cakupan Anda.');
        }

        $oldValues = $clinic->only(['name', 'legal_name', 'address', 'phone', 'email', 'timezone']);
        $clinic->fill([
            'name' => $data['name'],
            'legal_name' => $this->nullable($data['legal_name'] ?? null),
            'address' => $this->nullable($data['address'] ?? null),
            'phone' => $this->nullable($data['phone'] ?? null),
            'email' => $this->nullable($data['email'] ?? null),
            'timezone' => $data['timezone'],
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $clinic->id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'clinic.profile_updated',
            recordType: 'clinics',
            recordId: $clinic->id,
            oldValues: $oldValues,
            newValues: $clinic->only(['name', 'legal_name', 'address', 'phone', 'email', 'timezone']),
            request: $request,
        );

        return $clinic;
    }

    /** @param array<string, mixed> $data */
    public function createService(User $actor, array $data, Request $request): ServiceCatalog
    {
        $service = ServiceCatalog::query()->create([
            'clinic_id' => $actor->clinic_id,
            'service_code' => strtoupper(trim((string) $data['service_code'])),
            'name' => trim((string) $data['name']),
            'category' => $this->nullable($data['category'] ?? null),
            'description' => $this->nullable($data['description'] ?? null),
            'default_price' => $data['default_price'],
            'is_billable' => (bool) ($data['is_billable'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'service.created',
            recordType: 'service_catalog',
            recordId: $service->id,
            newValues: $service->only(['service_code', 'name', 'category', 'default_price', 'is_billable', 'is_active']),
            request: $request,
        );

        return $service;
    }

    /** @param array<string, mixed> $data */
    public function updateService(User $actor, ServiceCatalog $service, array $data, Request $request): ServiceCatalog
    {
        $this->assertClinic($actor, $service->clinic_id);
        $oldValues = $service->only(['service_code', 'name', 'category', 'default_price', 'is_billable', 'is_active']);

        $service->fill([
            'service_code' => strtoupper(trim((string) $data['service_code'])),
            'name' => trim((string) $data['name']),
            'category' => $this->nullable($data['category'] ?? null),
            'description' => $this->nullable($data['description'] ?? null),
            'default_price' => $data['default_price'],
            'is_billable' => (bool) ($data['is_billable'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'service.updated',
            recordType: 'service_catalog',
            recordId: $service->id,
            oldValues: $oldValues,
            newValues: $service->only(['service_code', 'name', 'category', 'default_price', 'is_billable', 'is_active']),
            request: $request,
        );

        return $service;
    }

    /** @param array<string, mixed> $data */
    public function createPractitioner(User $actor, array $data, Request $request): Practitioner
    {
        $practitioner = Practitioner::query()->create([
            'clinic_id' => $actor->clinic_id,
            'user_id' => $data['user_id'],
            'practitioner_type' => $data['practitioner_type'],
            'license_number' => $this->nullable($data['license_number'] ?? null),
            'specialty' => $this->nullable($data['specialty'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'practitioner.created',
            recordType: 'practitioners',
            recordId: $practitioner->id,
            newValues: $practitioner->only(['user_id', 'practitioner_type', 'license_number', 'specialty', 'is_active']),
            request: $request,
        );

        return $practitioner->load('user:id,name');
    }

    /** @param array<string, mixed> $data */
    public function updatePractitioner(User $actor, Practitioner $practitioner, array $data, Request $request): Practitioner
    {
        $this->assertClinic($actor, $practitioner->clinic_id);
        $oldValues = $practitioner->only(['practitioner_type', 'license_number', 'specialty', 'is_active']);

        $practitioner->fill([
            'practitioner_type' => $data['practitioner_type'],
            'license_number' => $this->nullable($data['license_number'] ?? null),
            'specialty' => $this->nullable($data['specialty'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'practitioner.updated',
            recordType: 'practitioners',
            recordId: $practitioner->id,
            oldValues: $oldValues,
            newValues: $practitioner->only(['practitioner_type', 'license_number', 'specialty', 'is_active']),
            request: $request,
        );

        return $practitioner->load('user:id,name');
    }

    /** @param array<string, mixed> $data */
    public function createSchedule(User $actor, array $data, Request $request): DoctorSchedule
    {
        $schedule = DoctorSchedule::query()->create([
            'clinic_id' => $actor->clinic_id,
            'practitioner_id' => $data['practitioner_id'],
            'day_of_week' => (int) $data['day_of_week'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'slot_duration_min' => $data['slot_duration_min'] ?? null,
            'quota' => $data['quota'] ?? null,
            'effective_from' => $data['effective_from'] ?? null,
            'effective_until' => $data['effective_until'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'schedule.created',
            recordType: 'doctor_schedules',
            recordId: $schedule->id,
            newValues: $schedule->only(['practitioner_id', 'day_of_week', 'start_time', 'end_time', 'quota', 'is_active']),
            request: $request,
        );

        return $schedule;
    }

    /** @param array<string, mixed> $data */
    public function updateSchedule(User $actor, DoctorSchedule $schedule, array $data, Request $request): DoctorSchedule
    {
        $this->assertClinic($actor, $schedule->clinic_id);
        $oldValues = $schedule->only(['day_of_week', 'start_time', 'end_time', 'slot_duration_min', 'quota', 'is_active']);

        $schedule->fill([
            'practitioner_id' => $data['practitioner_id'],
            'day_of_week' => (int) $data['day_of_week'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'slot_duration_min' => $data['slot_duration_min'] ?? null,
            'quota' => $data['quota'] ?? null,
            'effective_from' => $data['effective_from'] ?? null,
            'effective_until' => $data['effective_until'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'schedule.updated',
            recordType: 'doctor_schedules',
            recordId: $schedule->id,
            oldValues: $oldValues,
            newValues: $schedule->only(['day_of_week', 'start_time', 'end_time', 'slot_duration_min', 'quota', 'is_active']),
            request: $request,
        );

        return $schedule;
    }

    public function deleteSchedule(User $actor, DoctorSchedule $schedule, Request $request): void
    {
        $this->assertClinic($actor, $schedule->clinic_id);
        $oldValues = $schedule->only(['practitioner_id', 'day_of_week', 'start_time', 'end_time']);
        $id = $schedule->id;
        $schedule->delete();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'schedule.deleted',
            recordType: 'doctor_schedules',
            recordId: $id,
            oldValues: $oldValues,
            request: $request,
        );
    }

    /** @param array<string, mixed> $data */
    public function createScheduleException(User $actor, array $data, Request $request): ScheduleException
    {
        $exception = ScheduleException::query()->create([
            'clinic_id' => $actor->clinic_id,
            'practitioner_id' => $data['practitioner_id'],
            'exception_date' => $data['exception_date'],
            'exception_type' => $data['exception_type'],
            'start_time' => $data['exception_type'] === 'custom_hours' ? ($data['start_time'] ?? null) : null,
            'end_time' => $data['exception_type'] === 'custom_hours' ? ($data['end_time'] ?? null) : null,
            'reason' => $this->nullable($data['reason'] ?? null),
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'schedule_exception.created',
            recordType: 'schedule_exceptions',
            recordId: $exception->id,
            newValues: $exception->only(['practitioner_id', 'exception_date', 'exception_type', 'start_time', 'end_time', 'reason']),
            request: $request,
        );

        return $exception;
    }

    public function deleteScheduleException(User $actor, ScheduleException $exception, Request $request): void
    {
        $this->assertClinic($actor, $exception->clinic_id);
        $oldValues = $exception->only(['practitioner_id', 'exception_date', 'exception_type']);
        $id = $exception->id;
        $exception->delete();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'schedule_exception.deleted',
            recordType: 'schedule_exceptions',
            recordId: $id,
            oldValues: $oldValues,
            request: $request,
        );
    }

    private function assertClinic(User $actor, string $recordClinicId): void
    {
        if ($actor->clinic_id !== $recordClinicId) {
            abort(403, 'Data berada di luar cakupan klinik Anda.');
        }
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
