<?php

namespace App\Modules\MedicalRecord\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Laboratory\Contracts\LaboratoryOrderContract;
use App\Modules\MedicalRecord\Http\Requests\AmendMedicalRecordRequest;
use App\Modules\MedicalRecord\Http\Requests\SaveMedicalRecordRequest;
use App\Modules\MedicalRecord\Http\Requests\StoreVitalSignRequest;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\MedicalRecord\Models\VitalSign;
use App\Modules\MedicalRecord\Services\MedicalRecordService;
use App\Modules\Patient\Contracts\PatientSummaryQuery;
use App\Modules\Pharmacy\Contracts\PharmacyPrescriptionContract;
use App\Modules\Visit\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MedicalRecordController extends Controller
{
    public function __construct(
        private readonly MedicalRecordService $recordService,
        private readonly PatientSummaryQuery $patientQuery,
        private readonly ClinicCatalogQuery $catalogQuery,
        private readonly PharmacyPrescriptionContract $pharmacyContract,
        private readonly LaboratoryOrderContract $laboratoryContract,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $date = (string) $request->query('date', now()->toDateString());
        $search = trim((string) $request->query('search', ''));

        $rows = DB::table('visits')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->leftJoin('queue_entries', 'queue_entries.visit_id', '=', 'visits.id')
            ->leftJoin('practitioners', 'practitioners.id', '=', 'visits.primary_practitioner_id')
            ->leftJoin('users as doctor_users', 'doctor_users.id', '=', 'practitioners.user_id')
            ->where('visits.clinic_id', $clinicId)
            ->where('visits.status', '!=', 'cancelled')
            ->whereDate('visits.registered_at', $date)
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($sub) use ($like): void {
                    $sub->where('patients.full_name', 'like', $like)
                        ->orWhere('patients.patient_number', 'like', $like)
                        ->orWhere('visits.visit_number', 'like', $like);
                });
            })
            ->orderByDesc('queue_entries.priority_level')
            ->orderBy('queue_entries.queue_number')
            ->orderBy('visits.registered_at')
            ->get([
                'visits.id as visit_id',
                'visits.visit_number',
                'visits.status as visit_status',
                'visits.chief_complaint',
                'visits.registered_at',
                'patients.id as patient_id',
                'patients.patient_number',
                'patients.full_name as patient_name',
                'queue_entries.display_number',
                'queue_entries.status as queue_status',
                'doctor_users.name as doctor_name',
            ]);

        $visitIds = $rows->pluck('visit_id')->unique()->values()->all();
        $patientIds = $rows->pluck('patient_id')->unique()->values()->all();

        $allergyCounts = count($patientIds) > 0
            ? DB::table('patient_allergies')
                ->whereIn('patient_id', $patientIds)
                ->where('is_active', true)
                ->selectRaw('patient_id, COUNT(*) as total')
                ->groupBy('patient_id')
                ->pluck('total', 'patient_id')
            : collect();

        $rmeCounts = count($visitIds) > 0
            ? DB::table('medical_records')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->selectRaw("visit_id, SUM(CASE WHEN status = 'signed' AND record_type = 'doctor_note' THEN 1 ELSE 0 END) as signed_doctor, COUNT(*) as total_records")
                ->groupBy('visit_id')
                ->get()
                ->keyBy('visit_id')
            : collect();

        $worklist = $rows->map(function ($row) use ($allergyCounts, $rmeCounts): array {
            $rme = $rmeCounts->get($row->visit_id);

            return [
                'visit_id' => $row->visit_id,
                'visit_number' => $row->visit_number,
                'visit_status' => $row->visit_status,
                'chief_complaint' => $row->chief_complaint,
                'registered_at' => $row->registered_at,
                'patient_id' => $row->patient_id,
                'patient_number' => $row->patient_number,
                'patient_name' => $row->patient_name,
                'display_number' => $row->display_number,
                'queue_status' => $row->queue_status,
                'doctor_name' => $row->doctor_name ?? 'Belum dipilih',
                'allergy_count' => (int) ($allergyCounts->get($row->patient_id, 0)),
                'total_records' => (int) ($rme->total_records ?? 0),
                'has_signed_doctor_note' => ((int) ($rme->signed_doctor ?? 0)) > 0,
            ];
        })->values();

        return Inertia::render('MedicalRecord::RmeWorklist', [
            'date' => $date,
            'search' => $search,
            'worklist' => $worklist,
        ]);
    }

    public function showVisit(Request $request, Visit $visit): Response
    {
        $user = $request->user();
        if ($visit->clinic_id !== $user->clinic_id) {
            abort(403, 'Kunjungan berada di luar cakupan klinik Anda.');
        }

        $patient = $this->patientQuery->findSummary($visit->clinic_id, $visit->patient_id);

        $vitals = VitalSign::query()
            ->where('clinic_id', $visit->clinic_id)
            ->where('visit_id', $visit->id)
            ->with('recorder:id,name')
            ->orderByDesc('measured_at')
            ->get()
            ->map(fn (VitalSign $item): array => [
                'id' => $item->id,
                'measured_at' => $item->measured_at?->toIso8601String(),
                'recorder_name' => $item->recorder?->name ?? 'Petugas',
                'systolic_mmhg' => $item->systolic_mmhg,
                'diastolic_mmhg' => $item->diastolic_mmhg,
                'heart_rate_bpm' => $item->heart_rate_bpm,
                'respiratory_rate' => $item->respiratory_rate,
                'temperature_c' => $item->temperature_c,
                'oxygen_saturation' => $item->oxygen_saturation,
                'weight_kg' => $item->weight_kg,
                'height_cm' => $item->height_cm,
                'bmi' => $item->bmi,
                'pain_scale' => $item->pain_scale,
                'notes' => $item->notes,
            ])
            ->values();

        $records = MedicalRecord::query()
            ->where('clinic_id', $visit->clinic_id)
            ->where('visit_id', $visit->id)
            ->with(['author:id,name', 'signer:id,name', 'diagnoses', 'clinicalActions.practitioner.user:id,name', 'amendments.author:id,name'])
            ->orderByDesc('recorded_at')
            ->get();

        foreach ($records as $record) {
            $this->recordService->logRecordAccess(
                clinicId: $visit->clinic_id,
                medicalRecordId: $record->id,
                patientId: $visit->patient_id,
                actor: $user,
                action: 'view',
                purpose: 'Pembukaan lembar RME kunjungan',
                request: $request,
            );
        }

        $previousRecords = MedicalRecord::query()
            ->where('clinic_id', $visit->clinic_id)
            ->where('patient_id', $visit->patient_id)
            ->where('visit_id', '!=', $visit->id)
            ->where('status', 'signed')
            ->with(['author:id,name'])
            ->orderByDesc('recorded_at')
            ->limit(10)
            ->get()
            ->map(fn (MedicalRecord $item): array => [
                'id' => $item->id,
                'visit_id' => $item->visit_id,
                'record_type' => $item->record_type,
                'assessment' => $item->assessment,
                'plan' => $item->plan,
                'author_name' => $item->author?->name ?? 'Tenaga Kesehatan',
                'recorded_at' => $item->recorded_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('MedicalRecord::VisitRme', [
            'visit' => [
                'id' => $visit->id,
                'visit_number' => $visit->visit_number,
                'status' => $visit->status,
                'chief_complaint' => $visit->chief_complaint,
                'payment_guarantee' => $visit->payment_guarantee,
                'registered_at' => $visit->registered_at?->toIso8601String(),
            ],
            'patient' => $patient,
            'vitals' => $vitals,
            'records' => $records->map(fn (MedicalRecord $record): array => [
                'id' => $record->id,
                'record_type' => $record->record_type,
                'status' => $record->status,
                'author_name' => $record->author?->name ?? 'Petugas',
                'signer_name' => $record->signer?->name,
                'subjective' => $record->subjective,
                'objective' => $record->objective,
                'assessment' => $record->assessment,
                'plan' => $record->plan,
                'notes' => $record->notes,
                'recorded_at' => $record->recorded_at?->toIso8601String(),
                'signed_at' => $record->signed_at?->toIso8601String(),
                'diagnoses' => $record->diagnoses->map(fn ($diag): array => [
                    'id' => $diag->id,
                    'diagnosis_code' => $diag->diagnosis_code,
                    'coding_system' => $diag->coding_system,
                    'diagnosis_name' => $diag->diagnosis_name,
                    'diagnosis_type' => $diag->diagnosis_type,
                    'notes' => $diag->notes,
                ])->values(),
                'clinical_actions' => $record->clinicalActions->map(fn ($action): array => [
                    'id' => $action->id,
                    'action_name' => $action->action_name,
                    'practitioner_name' => $action->practitioner?->user?->name,
                    'notes' => $action->notes,
                ])->values(),
                'amendments' => $record->amendments->map(fn ($amend): array => [
                    'id' => $amend->id,
                    'version_number' => $amend->version_number,
                    'reason' => $amend->reason,
                    'previous_content' => $amend->previous_content,
                    'amended_content' => $amend->amended_content,
                    'author_name' => $amend->author?->name ?? 'Dokter',
                    'amended_at' => $amend->amended_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'previousRecords' => $previousRecords,
            'services' => $this->catalogQuery->activeServices($visit->clinic_id),
            'practitioners' => $this->catalogQuery->activePractitioners($visit->clinic_id),
            'prescriptions' => $this->pharmacyContract->prescriptionsForVisit($visit->clinic_id, $visit->id),
            'medicines' => $this->pharmacyContract->catalogWithStock($visit->clinic_id),
            'labOrders' => $this->laboratoryContract->ordersForVisit($visit->clinic_id, $visit->id),
            'labTests' => $this->laboratoryContract->activeTests($visit->clinic_id),
            'permissions' => [
                'canCreate' => $user->hasPermission('medical_records.create'),
                'canSign' => $user->hasPermission('medical_records.sign'),
                'canAmend' => $user->hasPermission('medical_records.amend'),
                'canPrescribe' => $user->hasPermission('prescriptions.create'),
                'canOrderLab' => $user->hasPermission('lab_orders.create'),
                'canViewLab' => $user->hasPermission('lab_orders.view'),
            ],
        ]);
    }

    public function storeVitals(StoreVitalSignRequest $request, Visit $visit): RedirectResponse
    {
        $this->recordService->recordVitalSigns($request->user(), $visit, $request->validated(), $request);

        return redirect()->route('rme.visits.show', $visit->id)
            ->with('success', 'Tanda vital pasien berhasil dicatat.');
    }

    public function storeRecord(SaveMedicalRecordRequest $request, Visit $visit): RedirectResponse
    {
        $record = $this->recordService->createDraftRecord($request->user(), $visit, $request->validated(), $request);

        return redirect()->route('rme.visits.show', $visit->id)
            ->with('success', "Draft catatan ({$record->record_type}) berhasil disimpan.");
    }

    public function updateRecord(SaveMedicalRecordRequest $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $record = $this->recordService->updateDraftRecord($request->user(), $medicalRecord, $request->validated(), $request);

        return redirect()->route('rme.visits.show', $record->visit_id)
            ->with('success', 'Draft catatan RME berhasil diperbarui.');
    }

    public function sign(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        if (! $request->user()->hasPermission('medical_records.sign')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengesahkan catatan RME.');
        }

        $record = $this->recordService->signRecord($request->user(), $medicalRecord, $request);

        return redirect()->route('rme.visits.show', $record->visit_id)
            ->with('success', 'Catatan RME telah disahkan dan bersifat final.');
    }

    public function amend(AmendMedicalRecordRequest $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $amendment = $this->recordService->amendRecord($request->user(), $medicalRecord, $request->validated(), $request);

        return redirect()->route('rme.visits.show', $medicalRecord->visit_id)
            ->with('success', "Amendemen versi {$amendment->version_number} berhasil ditambahkan.");
    }
}
