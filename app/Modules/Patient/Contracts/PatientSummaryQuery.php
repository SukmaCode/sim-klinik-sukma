<?php

namespace App\Modules\Patient\Contracts;

use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Services\PatientService;

class PatientSummaryQuery
{
    public function __construct(
        private readonly PatientService $patientService,
    ) {}

    /** @return array{id: string, patient_number: string, full_name: string, sex: ?string, date_of_birth: ?string, status: string, has_nik: bool, masked_nik: ?string, active_allergies: list<array{id: string, allergen: string, severity: ?string, reaction: ?string}>}|null */
    public function findSummary(string $clinicId, string $patientId): ?array
    {
        $patient = Patient::query()
            ->where('clinic_id', $clinicId)
            ->where('id', $patientId)
            ->with([
                'identifiers' => fn ($query) => $query->where('identifier_type', 'nik'),
                'allergies' => fn ($query) => $query->where('is_active', true)->orderBy('allergen'),
            ])
            ->first();

        if (! $patient) {
            return null;
        }

        $nikRow = $patient->identifiers->first();

        return [
            'id' => $patient->id,
            'patient_number' => $patient->patient_number,
            'full_name' => $patient->full_name,
            'sex' => $patient->sex,
            'date_of_birth' => $patient->date_of_birth?->toDateString(),
            'status' => $patient->status,
            'has_nik' => $nikRow !== null,
            'masked_nik' => $nikRow ? $this->patientService->decryptAndMaskNik($nikRow->identifier_value_encrypted) : null,
            'active_allergies' => $patient->allergies->map(fn ($allergy): array => [
                'id' => $allergy->id,
                'allergen' => $allergy->allergen,
                'severity' => $allergy->severity,
                'reaction' => $allergy->reaction,
            ])->values()->all(),
        ];
    }

    /** @return list<array{id: string, patient_number: string, full_name: string, date_of_birth: ?string, sex: ?string, has_nik: bool, masked_nik: ?string, allergy_count: int}> */
    public function searchQuick(string $clinicId, string $term, int $limit = 10): array
    {
        $clean = trim($term);
        if ($clean === '') {
            return [];
        }

        $nikHash = preg_match('/^\d{16}$/', $clean) === 1
            ? $this->patientService->hashIdentifier($clean)
            : null;

        return Patient::query()
            ->where('clinic_id', $clinicId)
            ->where('status', '!=', 'merged')
            ->where(function ($query) use ($clean, $nikHash): void {
                $like = "%{$clean}%";
                $query->where('patient_number', 'like', $like)
                    ->orWhere('full_name', 'like', $like);

                if ($nikHash !== null) {
                    $query->orWhereHas('identifiers', function ($idQuery) use ($nikHash): void {
                        $idQuery->where('identifier_type', 'nik')
                            ->where('identifier_hash', $nikHash);
                    });
                }
            })
            ->with([
                'identifiers' => fn ($query) => $query->where('identifier_type', 'nik'),
                'allergies' => fn ($query) => $query->where('is_active', true),
            ])
            ->orderBy('full_name')
            ->limit($limit)
            ->get()
            ->map(function (Patient $patient): array {
                $nikRow = $patient->identifiers->first();

                return [
                    'id' => $patient->id,
                    'patient_number' => $patient->patient_number,
                    'full_name' => $patient->full_name,
                    'date_of_birth' => $patient->date_of_birth?->toDateString(),
                    'sex' => $patient->sex,
                    'has_nik' => $nikRow !== null,
                    'masked_nik' => $nikRow ? $this->patientService->decryptAndMaskNik($nikRow->identifier_value_encrypted) : null,
                    'allergy_count' => $patient->allergies->count(),
                ];
            })
            ->values()
            ->all();
    }
}
