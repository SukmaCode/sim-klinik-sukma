<?php

namespace App\Modules\Patient\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Patient\Http\Requests\MergePatientRequest;
use App\Modules\Patient\Http\Requests\StorePatientAllergyRequest;
use App\Modules\Patient\Http\Requests\StorePatientContactRequest;
use App\Modules\Patient\Http\Requests\StorePatientRequest;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientAllergy;
use App\Modules\Patient\Models\PatientContact;
use App\Modules\Patient\Models\PatientDocument;
use App\Modules\Patient\Services\PatientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function __construct(
        private readonly PatientService $patientService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $search = trim((string) $request->query('search', ''));
        $nikStatus = (string) $request->query('nik_status', 'all');

        $nikHash = preg_match('/^\d{16}$/', $search) === 1
            ? $this->patientService->hashIdentifier($search)
            : null;

        $patients = Patient::query()
            ->where('clinic_id', $clinicId)
            ->where('status', '!=', 'merged')
            ->when($search !== '', function ($query) use ($search, $nikHash): void {
                $like = "%{$search}%";
                $query->where(function ($nested) use ($like, $nikHash): void {
                    $nested->where('patient_number', 'like', $like)
                        ->orWhere('full_name', 'like', $like);

                    if ($nikHash !== null) {
                        $nested->orWhereHas('identifiers', fn ($q) => $q->where('identifier_type', 'nik')->where('identifier_hash', $nikHash));
                    }
                });
            })
            ->when($nikStatus === 'missing', fn ($query) => $query->whereDoesntHave('identifiers', fn ($q) => $q->where('identifier_type', 'nik')))
            ->when($nikStatus === 'complete', fn ($query) => $query->whereHas('identifiers', fn ($q) => $q->where('identifier_type', 'nik')))
            ->with([
                'identifiers' => fn ($query) => $query->where('identifier_type', 'nik'),
                'allergies' => fn ($query) => $query->where('is_active', true),
                'contacts' => fn ($query) => $query->where('contact_type', 'phone')->orderByDesc('is_primary'),
            ])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(function (Patient $patient): array {
                $nikRow = $patient->identifiers->first();
                $phone = $patient->contacts->first();

                return [
                    'id' => $patient->id,
                    'patient_number' => $patient->patient_number,
                    'full_name' => $patient->full_name,
                    'sex' => $patient->sex,
                    'date_of_birth' => $patient->date_of_birth?->toDateString(),
                    'status' => $patient->status,
                    'has_nik' => $nikRow !== null,
                    'masked_nik' => $nikRow ? $this->patientService->decryptAndMaskNik($nikRow->identifier_value_encrypted) : null,
                    'phone' => $phone?->contact_value,
                    'active_allergy_count' => $patient->allergies->count(),
                ];
            })
            ->values();

        return Inertia::render('Patient::PatientsIndex', [
            'patients' => $patients,
            'filters' => [
                'search' => $search,
                'nik_status' => $nikStatus,
            ],
            'canCreate' => $request->user()->hasPermission('patients.create'),
        ]);
    }

    public function duplicates(Request $request): JsonResponse
    {
        $candidates = $this->patientService->detectDuplicates(
            clinicId: $request->user()->clinic_id,
            nik: $request->query('nik'),
            fullName: $request->query('full_name'),
            dateOfBirth: $request->query('date_of_birth'),
            excludePatientId: $request->query('exclude_id'),
        );

        return response()->json(['duplicates' => $candidates]);
    }

    public function store(StorePatientRequest $request): RedirectResponse
    {
        $patient = $this->patientService->createPatient($request->user(), $request->validated(), $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', "Pasien {$patient->full_name} berhasil didaftarkan dengan No. RM {$patient->patient_number}.");
    }

    public function show(Request $request, Patient $patient): Response
    {
        if ($patient->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Data pasien berada di luar cakupan klinik Anda.');
        }

        $patient->load([
            'identifiers' => fn ($query) => $query->where('identifier_type', 'nik'),
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('contact_type'),
            'allergies' => fn ($query) => $query->orderByDesc('is_active')->orderByDesc('recorded_at'),
        ]);

        $nikRow = $patient->identifiers->first();

        $visits = DB::table('visits')
            ->where('clinic_id', $patient->clinic_id)
            ->where('patient_id', $patient->id)
            ->orderByDesc('registered_at')
            ->limit(25)
            ->get(['id', 'visit_number', 'visit_type', 'status', 'payment_guarantee', 'registered_at'])
            ->all();

        $mergeCandidates = $request->user()->hasPermission('patients.merge')
            ? Patient::query()
                ->where('clinic_id', $patient->clinic_id)
                ->where('status', 'active')
                ->where('id', '!=', $patient->id)
                ->orderBy('full_name')
                ->limit(100)
                ->get(['id', 'patient_number', 'full_name', 'date_of_birth'])
            : collect();

        $documents = PatientDocument::query()
            ->where('clinic_id', $patient->clinic_id)
            ->where('patient_id', $patient->id)
            ->whereNull('deleted_at')
            ->with('uploader:id,name')
            ->orderByDesc('uploaded_at')
            ->get()
            ->map(fn (PatientDocument $doc): array => [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'original_filename' => $doc->original_filename,
                'file_size_bytes' => $doc->file_size_bytes,
                'notes' => $doc->notes,
                'uploader_name' => $doc->uploader?->name ?? '-',
                'uploaded_at' => $doc->uploaded_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Patient::PatientDetail', [
            'patient' => [
                'id' => $patient->id,
                'patient_number' => $patient->patient_number,
                'full_name' => $patient->full_name,
                'preferred_name' => $patient->preferred_name,
                'sex' => $patient->sex,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
                'place_of_birth' => $patient->place_of_birth,
                'marital_status' => $patient->marital_status,
                'occupation' => $patient->occupation,
                'blood_type' => $patient->blood_type,
                'address' => $patient->address,
                'city' => $patient->city,
                'province' => $patient->province,
                'postal_code' => $patient->postal_code,
                'status' => $patient->status,
                'merged_into_patient_id' => $patient->merged_into_patient_id,
                'notes' => $patient->notes,
                'has_nik' => $nikRow !== null,
                'masked_nik' => $nikRow ? $this->patientService->decryptAndMaskNik($nikRow->identifier_value_encrypted) : null,
            ],
            'contacts' => $patient->contacts->map(fn (PatientContact $contact): array => [
                'id' => $contact->id,
                'contact_type' => $contact->contact_type,
                'contact_name' => $contact->contact_name,
                'contact_value' => $contact->contact_value,
                'relationship' => $contact->relationship,
                'is_primary' => $contact->is_primary,
            ])->values(),
            'allergies' => $patient->allergies->map(fn (PatientAllergy $allergy): array => [
                'id' => $allergy->id,
                'allergen' => $allergy->allergen,
                'reaction' => $allergy->reaction,
                'severity' => $allergy->severity,
                'notes' => $allergy->notes,
                'is_active' => $allergy->is_active,
                'recorded_at' => $allergy->recorded_at?->toIso8601String(),
            ])->values(),
            'visits' => $visits,
            'documents' => $documents,
            'mergeCandidates' => $mergeCandidates,
            'canUpdate' => $request->user()->hasPermission('patients.update'),
            'canMerge' => $request->user()->hasPermission('patients.merge'),
        ]);
    }

    public function update(StorePatientRequest $request, Patient $patient): RedirectResponse
    {
        $this->patientService->updatePatient($request->user(), $patient, $request->validated(), $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Data administratif pasien berhasil diperbarui.');
    }

    public function storeContact(StorePatientContactRequest $request, Patient $patient): RedirectResponse
    {
        $this->patientService->addContact($request->user(), $patient, $request->validated(), $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Kontak pasien berhasil ditambahkan.');
    }

    public function destroyContact(Request $request, Patient $patient, PatientContact $contact): RedirectResponse
    {
        $this->patientService->deleteContact($request->user(), $patient, $contact, $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Kontak pasien berhasil dihapus.');
    }

    public function storeAllergy(StorePatientAllergyRequest $request, Patient $patient): RedirectResponse
    {
        $this->patientService->addAllergy($request->user(), $patient, $request->validated(), $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Data alergi pasien berhasil dicatat.');
    }

    public function toggleAllergy(Request $request, Patient $patient, PatientAllergy $allergy): RedirectResponse
    {
        $this->patientService->toggleAllergy($request->user(), $patient, $allergy, $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Status alergi pasien berhasil diperbarui.');
    }

    public function merge(MergePatientRequest $request, Patient $patient): RedirectResponse
    {
        $target = Patient::query()->findOrFail($request->validated('target_patient_id'));
        $this->patientService->mergePatients(
            actor: $request->user(),
            source: $patient,
            target: $target,
            reason: (string) $request->validated('reason'),
            request: $request,
        );

        return redirect()->route('patients.show', $target->id)
            ->with('success', "Data pasien {$patient->patient_number} berhasil digabungkan ke {$target->patient_number}.");
    }
}
