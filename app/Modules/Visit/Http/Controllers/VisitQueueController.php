<?php

namespace App\Modules\Visit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Patient\Contracts\PatientSummaryQuery;
use App\Modules\Visit\Events\QueueUpdated;
use App\Modules\Visit\Http\Requests\CancelVisitRequest;
use App\Modules\Visit\Http\Requests\StoreVisitRequest;
use App\Modules\Visit\Models\QueueCall;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use App\Modules\Visit\Services\VisitRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VisitQueueController extends Controller
{
    public function __construct(
        private readonly VisitRegistrationService $registrationService,
        private readonly PatientSummaryQuery $patientQuery,
        private readonly ClinicCatalogQuery $catalogQuery,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $date = (string) $request->query('date', now()->toDateString());
        $queueTypeFilter = (string) $request->query('queue_type_id', 'all');
        $patientSearch = trim((string) $request->query('patient_search', ''));

        $queueTypes = QueueType::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'service_area']);

        $entries = QueueEntry::query()
            ->where('clinic_id', $clinicId)
            ->whereDate('queue_date', $date)
            ->when($queueTypeFilter !== 'all' && $queueTypeFilter !== '', fn ($query) => $query->where('queue_type_id', $queueTypeFilter))
            ->with(['queueType:id,code,name', 'visit'])
            ->orderByDesc('priority_level')
            ->orderBy('queue_number')
            ->get();

        $visitIds = $entries->pluck('visit_id')->unique()->values()->all();
        $patientIds = $entries->pluck('visit.patient_id')->filter()->unique()->values()->all();

        $patientsMap = count($patientIds) > 0
            ? DB::table('patients')->whereIn('id', $patientIds)->get(['id', 'patient_number', 'full_name'])->keyBy('id')
            : collect();

        $practitionerIds = $entries->pluck('visit.primary_practitioner_id')->filter()->unique()->values()->all();
        $practitionersMap = count($practitionerIds) > 0
            ? DB::table('practitioners')
                ->join('users', 'users.id', '=', 'practitioners.user_id')
                ->whereIn('practitioners.id', $practitionerIds)
                ->get(['practitioners.id', 'users.name'])
                ->keyBy('id')
            : collect();

        // Read-only billing status lookup so Visit status stays strictly separated from Billing status.
        $invoicesByVisit = count($visitIds) > 0
            ? DB::table('invoices')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->orderByDesc('created_at')
                ->get(['visit_id', 'status'])
                ->groupBy('visit_id')
                ->map(fn ($group) => $group->first()->status)
            : collect();

        $queueRows = $entries->map(function (QueueEntry $entry) use ($patientsMap, $practitionersMap, $invoicesByVisit): array {
            $visit = $entry->visit;
            $patient = $visit ? $patientsMap->get($visit->patient_id) : null;
            $practitioner = ($visit && $visit->primary_practitioner_id) ? $practitionersMap->get($visit->primary_practitioner_id) : null;

            return [
                'id' => $entry->id,
                'visit_id' => $entry->visit_id,
                'visit_number' => $visit?->visit_number ?? '-',
                'display_number' => $entry->display_number,
                'priority_level' => $entry->priority_level,
                'queue_status' => $entry->status,
                'visit_status' => $visit?->status ?? 'registered',
                'billing_status' => $invoicesByVisit->get($entry->visit_id, 'unbilled'),
                'queue_type_id' => $entry->queue_type_id,
                'queue_type_name' => $entry->queueType?->name ?? 'Layanan',
                'patient_id' => $visit?->patient_id,
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'practitioner_name' => $practitioner?->name ?? 'Belum dipilih',
                'payment_guarantee' => $visit?->payment_guarantee ?? 'Umum',
                'called_at' => $entry->called_at?->toIso8601String(),
                'serving_at' => $entry->serving_at?->toIso8601String(),
            ];
        })->values();

        $activeCall = $queueRows->firstWhere('queue_status', 'called')
            ?? $queueRows->firstWhere('queue_status', 'serving');

        $patientMatches = $patientSearch !== ''
            ? $this->patientQuery->searchQuick($clinicId, $patientSearch, 8)
            : [];

        return Inertia::render('Visit::VisitsIndex', [
            'date' => $date,
            'queueTypeFilter' => $queueTypeFilter,
            'patientSearch' => $patientSearch,
            'queueTypes' => $queueTypes,
            'queueRows' => $queueRows,
            'activeCall' => $activeCall,
            'patientMatches' => $patientMatches,
            'services' => $this->catalogQuery->activeServices($clinicId),
            'doctors' => $this->catalogQuery->activePractitioners($clinicId, 'doctor'),
            'canCreate' => $request->user()->hasPermission('visits.create'),
            'canCall' => $request->user()->hasPermission('queues.call'),
        ]);
    }

    public function store(StoreVisitRequest $request): RedirectResponse
    {
        $visit = $this->registrationService->registerOutpatientVisit($request->user(), $request->validated(), $request);
        $entry = $visit->queueEntries->first();

        return redirect()->route('visits.index')
            ->with('success', "Kunjungan {$visit->visit_number} berhasil didaftarkan dengan nomor antrean {$entry?->display_number}.");
    }

    public function show(Request $request, Visit $visit): Response
    {
        if ($visit->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Kunjungan berada di luar cakupan klinik Anda.');
        }

        $visit->load(['services', 'queueEntries.queueType']);
        $patient = $this->patientQuery->findSummary($visit->clinic_id, $visit->patient_id);

        $serviceIds = $visit->services->pluck('service_id')->unique()->values()->all();
        $serviceMap = count($serviceIds) > 0
            ? DB::table('service_catalog')->whereIn('id', $serviceIds)->get(['id', 'service_code', 'name'])->keyBy('id')
            : collect();

        $billingStatus = DB::table('invoices')
            ->where('clinic_id', $visit->clinic_id)
            ->where('visit_id', $visit->id)
            ->orderByDesc('created_at')
            ->value('status') ?? 'unbilled';

        $entry = $visit->queueEntries->first();
        $callLogs = $entry
            ? QueueCall::query()
                ->where('queue_entry_id', $entry->id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (QueueCall $log): array => [
                    'id' => $log->id,
                    'call_type' => $log->call_type,
                    'previous_status' => $log->previous_status,
                    'new_status' => $log->new_status,
                    'notes' => $log->notes,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->all()
            : [];

        return Inertia::render('Visit::VisitDetail', [
            'visit' => [
                'id' => $visit->id,
                'visit_number' => $visit->visit_number,
                'status' => $visit->status,
                'billing_status' => $billingStatus,
                'visit_type' => $visit->visit_type,
                'registration_type' => $visit->registration_type,
                'payment_guarantee' => $visit->payment_guarantee,
                'chief_complaint' => $visit->chief_complaint,
                'registered_at' => $visit->registered_at?->toIso8601String(),
                'started_at' => $visit->started_at?->toIso8601String(),
                'completed_at' => $visit->completed_at?->toIso8601String(),
                'cancelled_at' => $visit->cancelled_at?->toIso8601String(),
            ],
            'patient' => $patient,
            'queueEntry' => $entry ? [
                'id' => $entry->id,
                'display_number' => $entry->display_number,
                'status' => $entry->status,
                'priority_level' => $entry->priority_level,
                'queue_type_name' => $entry->queueType?->name ?? 'Layanan',
            ] : null,
            'services' => $visit->services->map(fn ($item): array => [
                'id' => $item->id,
                'service_name' => $serviceMap->get($item->service_id)?->name ?? 'Layanan',
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'line_total' => (float) $item->line_total,
                'status' => $item->status,
            ])->values(),
            'callLogs' => $callLogs,
            'canManage' => $request->user()->hasPermission('visits.manage'),
            'canCall' => $request->user()->hasPermission('queues.call'),
            'canOpenRme' => $request->user()->hasPermission('medical_records.view'),
            'canOpenBilling' => $request->user()->hasPermission('invoices.view'),
        ]);
    }

    public function cancel(CancelVisitRequest $request, Visit $visit): RedirectResponse
    {
        $this->registrationService->cancelVisit($request->user(), $visit, (string) $request->validated('reason'), $request);

        return redirect()->route('visits.show', $visit->id)
            ->with('success', 'Kunjungan dan antrean terkait berhasil dibatalkan.');
    }

    public function display(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $today = now()->toDateString();

        $rows = DB::table('queue_entries')
            ->join('queue_types', 'queue_types.id', '=', 'queue_entries.queue_type_id')
            ->join('visits', 'visits.id', '=', 'queue_entries.visit_id')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('queue_entries.clinic_id', $clinicId)
            ->whereDate('queue_entries.queue_date', $today)
            ->whereIn('queue_entries.status', ['waiting', 'called', 'serving'])
            ->orderByDesc('queue_entries.priority_level')
            ->orderBy('queue_entries.queue_number')
            ->get([
                'queue_entries.id',
                'queue_entries.display_number',
                'queue_entries.status',
                'queue_entries.called_at',
                'queue_types.id as queue_type_id',
                'queue_types.code as queue_type_code',
                'queue_types.name as queue_type_name',
                'patients.full_name',
            ]);

        // Privacy rule QUE-04: ONLY initials, never full_name, NIK, RM, or diagnosis.
        $safeRows = $rows->map(fn ($row): array => [
            'id' => $row->id,
            'display_number' => $row->display_number,
            'status' => $row->status,
            'called_at' => $row->called_at,
            'queue_type_id' => $row->queue_type_id,
            'queue_type_code' => $row->queue_type_code,
            'queue_type_name' => $row->queue_type_name,
            'patient_initials' => QueueUpdated::initialsFromName($row->full_name),
        ]);

        $activeCalls = $safeRows->whereIn('status', ['called', 'serving'])->values()->all();

        $waitingByPoli = $safeRows->where('status', 'waiting')
            ->groupBy('queue_type_id')
            ->map(fn ($group): array => [
                'queue_type_name' => $group->first()['queue_type_name'],
                'queue_type_code' => $group->first()['queue_type_code'],
                'entries' => $group->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Visit::QueueDisplay', [
            'clinicId' => $clinicId,
            'activeCalls' => $activeCalls,
            'waitingByPoli' => $waitingByPoli,
            'updatedAt' => now()->toIso8601String(),
        ]);
    }
}
