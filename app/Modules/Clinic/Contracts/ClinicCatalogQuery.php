<?php

namespace App\Modules\Clinic\Contracts;

use App\Modules\Clinic\Models\DoctorSchedule;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ScheduleException;
use App\Modules\Clinic\Models\ServiceCatalog;
use Carbon\CarbonInterface;

class ClinicCatalogQuery
{
    /** @return list<array{id: string, service_code: string, name: string, category: ?string, default_price: float, is_billable: bool}> */
    public function activeServices(string $clinicId): array
    {
        return ServiceCatalog::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (ServiceCatalog $service): array => [
                'id' => $service->id,
                'service_code' => $service->service_code,
                'name' => $service->name,
                'category' => $service->category,
                'default_price' => (float) $service->default_price,
                'is_billable' => $service->is_billable,
            ])
            ->all();
    }

    /** @return array{id: string, service_code: string, name: string, category: ?string, default_price: float, is_billable: bool}|null */
    public function findActiveService(string $clinicId, string $serviceId): ?array
    {
        $service = ServiceCatalog::query()
            ->where('clinic_id', $clinicId)
            ->where('id', $serviceId)
            ->where('is_active', true)
            ->first();

        if (! $service) {
            return null;
        }

        return [
            'id' => $service->id,
            'service_code' => $service->service_code,
            'name' => $service->name,
            'category' => $service->category,
            'default_price' => (float) $service->default_price,
            'is_billable' => $service->is_billable,
        ];
    }

    /** @return list<array{id: string, user_id: string, name: string, practitioner_type: string, specialty: ?string, license_number: ?string}> */
    public function activePractitioners(string $clinicId, ?string $type = null): array
    {
        return Practitioner::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->when($type !== null, fn ($query) => $query->where('practitioner_type', $type))
            ->with('user:id,name')
            ->get()
            ->map(fn (Practitioner $practitioner): array => [
                'id' => $practitioner->id,
                'user_id' => $practitioner->user_id,
                'name' => $practitioner->user?->name ?? 'Tenaga Kesehatan',
                'practitioner_type' => $practitioner->practitioner_type,
                'specialty' => $practitioner->specialty,
                'license_number' => $practitioner->license_number,
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /** @return list<array{practitioner_id: string, practitioner_name: string, specialty: ?string, start_time: string, end_time: string, status: string, reason: ?string}> */
    public function schedulesForDate(string $clinicId, CarbonInterface $date): array
    {
        $dayOfWeek = $date->dayOfWeek;
        $dateString = $date->toDateString();

        $exceptions = ScheduleException::query()
            ->where('clinic_id', $clinicId)
            ->where('exception_date', $dateString)
            ->get()
            ->keyBy('practitioner_id');

        return DoctorSchedule::query()
            ->where('clinic_id', $clinicId)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->where(function ($query) use ($dateString): void {
                $query->whereNull('effective_from')->orWhere('effective_from', '<=', $dateString);
            })
            ->where(function ($query) use ($dateString): void {
                $query->whereNull('effective_until')->orWhere('effective_until', '>=', $dateString);
            })
            ->with('practitioner.user:id,name')
            ->orderBy('start_time')
            ->get()
            ->map(function (DoctorSchedule $schedule) use ($exceptions): array {
                /** @var ScheduleException|null $exception */
                $exception = $exceptions->get($schedule->practitioner_id);

                if ($exception?->exception_type === 'unavailable') {
                    return [
                        'practitioner_id' => $schedule->practitioner_id,
                        'practitioner_name' => $schedule->practitioner?->user?->name ?? 'Dokter',
                        'specialty' => $schedule->practitioner?->specialty,
                        'start_time' => substr($schedule->start_time, 0, 5),
                        'end_time' => substr($schedule->end_time, 0, 5),
                        'status' => 'unavailable',
                        'reason' => $exception->reason,
                    ];
                }

                if ($exception?->exception_type === 'custom_hours') {
                    return [
                        'practitioner_id' => $schedule->practitioner_id,
                        'practitioner_name' => $schedule->practitioner?->user?->name ?? 'Dokter',
                        'specialty' => $schedule->practitioner?->specialty,
                        'start_time' => substr((string) $exception->start_time, 0, 5),
                        'end_time' => substr((string) $exception->end_time, 0, 5),
                        'status' => 'custom_hours',
                        'reason' => $exception->reason,
                    ];
                }

                return [
                    'practitioner_id' => $schedule->practitioner_id,
                    'practitioner_name' => $schedule->practitioner?->user?->name ?? 'Dokter',
                    'specialty' => $schedule->practitioner?->specialty,
                    'start_time' => substr($schedule->start_time, 0, 5),
                    'end_time' => substr($schedule->end_time, 0, 5),
                    'status' => 'available',
                    'reason' => null,
                ];
            })
            ->values()
            ->all();
    }
}
