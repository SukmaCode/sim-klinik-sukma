<?php

namespace App\Modules\Clinic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Clinic\Http\Requests\StoreScheduleExceptionRequest;
use App\Modules\Clinic\Http\Requests\StoreScheduleRequest;
use App\Modules\Clinic\Models\DoctorSchedule;
use App\Modules\Clinic\Models\ScheduleException;
use App\Modules\Clinic\Services\ClinicMasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DoctorScheduleController extends Controller
{
    public function __construct(
        private readonly ClinicCatalogQuery $catalogQuery,
        private readonly ClinicMasterService $masterService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;

        $schedules = DoctorSchedule::query()
            ->where('clinic_id', $clinicId)
            ->with('practitioner.user:id,name')
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get()
            ->map(fn (DoctorSchedule $schedule): array => [
                'id' => $schedule->id,
                'practitioner_id' => $schedule->practitioner_id,
                'practitioner_name' => $schedule->practitioner?->user?->name ?? 'Dokter',
                'specialty' => $schedule->practitioner?->specialty,
                'day_of_week' => $schedule->day_of_week,
                'start_time' => substr($schedule->start_time, 0, 5),
                'end_time' => substr($schedule->end_time, 0, 5),
                'slot_duration_min' => $schedule->slot_duration_min,
                'quota' => $schedule->quota,
                'effective_from' => $schedule->effective_from?->toDateString(),
                'effective_until' => $schedule->effective_until?->toDateString(),
                'is_active' => $schedule->is_active,
            ]);

        $exceptions = ScheduleException::query()
            ->where('clinic_id', $clinicId)
            ->with('practitioner.user:id,name')
            ->orderByDesc('exception_date')
            ->limit(30)
            ->get()
            ->map(fn (ScheduleException $exception): array => [
                'id' => $exception->id,
                'practitioner_id' => $exception->practitioner_id,
                'practitioner_name' => $exception->practitioner?->user?->name ?? 'Dokter',
                'exception_date' => $exception->exception_date->toDateString(),
                'exception_type' => $exception->exception_type,
                'start_time' => $exception->start_time ? substr($exception->start_time, 0, 5) : null,
                'end_time' => $exception->end_time ? substr($exception->end_time, 0, 5) : null,
                'reason' => $exception->reason,
            ]);

        return Inertia::render('Clinic::SchedulesIndex', [
            'schedules' => $schedules,
            'exceptions' => $exceptions,
            'practitioners' => $this->catalogQuery->activePractitioners($clinicId, 'doctor'),
            'canManage' => $request->user()->hasPermission('system.settings.manage'),
        ]);
    }

    public function store(StoreScheduleRequest $request): RedirectResponse
    {
        $this->masterService->createSchedule($request->user(), $request->validated(), $request);

        return redirect()->route('clinic.schedules.index')
            ->with('success', 'Jadwal praktik dokter berhasil ditambahkan.');
    }

    public function update(StoreScheduleRequest $request, DoctorSchedule $schedule): RedirectResponse
    {
        $this->masterService->updateSchedule($request->user(), $schedule, $request->validated(), $request);

        return redirect()->route('clinic.schedules.index')
            ->with('success', 'Jadwal praktik dokter berhasil diperbarui.');
    }

    public function destroy(Request $request, DoctorSchedule $schedule): RedirectResponse
    {
        $this->masterService->deleteSchedule($request->user(), $schedule, $request);

        return redirect()->route('clinic.schedules.index')
            ->with('success', 'Jadwal praktik dokter berhasil dihapus.');
    }

    public function storeException(StoreScheduleExceptionRequest $request): RedirectResponse
    {
        $this->masterService->createScheduleException($request->user(), $request->validated(), $request);

        return redirect()->route('clinic.schedules.index')
            ->with('success', 'Pengecualian jadwal berhasil dicatat.');
    }

    public function destroyException(Request $request, ScheduleException $exception): RedirectResponse
    {
        $this->masterService->deleteScheduleException($request->user(), $exception, $request);

        return redirect()->route('clinic.schedules.index')
            ->with('success', 'Pengecualian jadwal berhasil dihapus.');
    }
}
