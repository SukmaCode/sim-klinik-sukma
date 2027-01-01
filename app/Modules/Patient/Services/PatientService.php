<?php

namespace App\Modules\Patient\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientAllergy;
use App\Modules\Patient\Models\PatientContact;
use App\Modules\Patient\Models\PatientIdentifier;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PatientService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function hashIdentifier(string $value): string
    {
        return hash_hmac('sha256', trim($value), (string) config('app.key'));
    }

    public function decryptAndMaskNik(?string $ciphertext): ?string
    {
        if (! $ciphertext) {
            return null;
        }

        try {
            $nik = Crypt::decryptString($ciphertext);
        } catch (Throwable) {
            return '****************';
        }

        if (strlen($nik) < 8) {
            return str_repeat('*', strlen($nik));
        }

        return substr($nik, 0, 4).str_repeat('*', max(strlen($nik) - 8, 4)).substr($nik, -4);
    }

    /** @return list<array{id: string, patient_number: string, full_name: string, date_of_birth: ?string, reason: string}> */
    public function detectDuplicates(
        string $clinicId,
        ?string $nik,
        ?string $fullName,
        ?string $dateOfBirth,
        ?string $excludePatientId = null,
    ): array {
        $matches = collect();

        $cleanNik = $this->nullable($nik);
        if ($cleanNik !== null && preg_match('/^\d{16}$/', $cleanNik) === 1) {
            $hash = $this->hashIdentifier($cleanNik);
            $byNik = Patient::query()
                ->where('clinic_id', $clinicId)
                ->where('status', '!=', 'merged')
                ->when($excludePatientId, fn ($query) => $query->where('id', '!=', $excludePatientId))
                ->whereHas('identifiers', function ($query) use ($hash): void {
                    $query->where('identifier_type', 'nik')->where('identifier_hash', $hash);
                })
                ->get(['id', 'patient_number', 'full_name', 'date_of_birth']);

            foreach ($byNik as $patient) {
                $matches->put($patient->id, [
                    'id' => $patient->id,
                    'patient_number' => $patient->patient_number,
                    'full_name' => $patient->full_name,
                    'date_of_birth' => $patient->date_of_birth?->toDateString(),
                    'reason' => 'NIK sudah terdaftar',
                ]);
            }
        }

        $cleanName = $this->nullable($fullName);
        if ($cleanName !== null) {
            $byName = Patient::query()
                ->where('clinic_id', $clinicId)
                ->where('status', '!=', 'merged')
                ->when($excludePatientId, fn ($query) => $query->where('id', '!=', $excludePatientId))
                ->where('full_name', 'like', "%{$cleanName}%")
                ->when($dateOfBirth, fn ($query) => $query->whereDate('date_of_birth', $dateOfBirth))
                ->limit(10)
                ->get(['id', 'patient_number', 'full_name', 'date_of_birth']);

            foreach ($byName as $patient) {
                if (! $matches->has($patient->id)) {
                    $matches->put($patient->id, [
                        'id' => $patient->id,
                        'patient_number' => $patient->patient_number,
                        'full_name' => $patient->full_name,
                        'date_of_birth' => $patient->date_of_birth?->toDateString(),
                        'reason' => $dateOfBirth ? 'Nama dan tanggal lahir serupa' : 'Nama serupa',
                    ]);
                }
            }
        }

        return $matches->values()->all();
    }

    /** @param array<string, mixed> $data */
    public function createPatient(User $actor, array $data, Request $request): Patient
    {
        $nik = $this->nullable($data['nik'] ?? null);

        return DB::transaction(function () use ($actor, $data, $nik, $request): Patient {
            if ($nik !== null) {
                $this->ensureUniqueNik($actor->clinic_id, $nik);
            }

            $prefix = 'RM-'.now()->format('Ym').'-';
            $patientNumber = $this->numberGenerator->next('patients', 'patient_number', $actor->clinic_id, $prefix, 4);

            $patient = Patient::query()->create([
                'clinic_id' => $actor->clinic_id,
                'patient_number' => $patientNumber,
                'full_name' => trim((string) $data['full_name']),
                'preferred_name' => $this->nullable($data['preferred_name'] ?? null),
                'sex' => $this->nullable($data['sex'] ?? null),
                'date_of_birth' => $this->nullable($data['date_of_birth'] ?? null),
                'place_of_birth' => $this->nullable($data['place_of_birth'] ?? null),
                'marital_status' => $this->nullable($data['marital_status'] ?? null),
                'occupation' => $this->nullable($data['occupation'] ?? null),
                'blood_type' => $this->nullable($data['blood_type'] ?? null),
                'address' => $this->nullable($data['address'] ?? null),
                'city' => $this->nullable($data['city'] ?? null),
                'province' => $this->nullable($data['province'] ?? null),
                'postal_code' => $this->nullable($data['postal_code'] ?? null),
                'status' => 'active',
                'notes' => $this->nullable($data['notes'] ?? null),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($nik !== null) {
                PatientIdentifier::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'patient_id' => $patient->id,
                    'identifier_type' => 'nik',
                    'identifier_hash' => $this->hashIdentifier($nik),
                    'identifier_value_encrypted' => Crypt::encryptString($nik),
                    'is_primary' => true,
                    'verified_at' => now(),
                ]);
            }

            $phone = $this->nullable($data['phone'] ?? null);
            if ($phone !== null) {
                PatientContact::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'patient_id' => $patient->id,
                    'contact_type' => 'phone',
                    'contact_name' => $patient->full_name,
                    'contact_value' => $phone,
                    'is_primary' => true,
                ]);
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'patient',
                action: 'patient.created',
                recordType: 'patients',
                recordId: $patient->id,
                newValues: [
                    'patient_number' => $patient->patient_number,
                    'full_name' => $patient->full_name,
                    'has_nik' => $nik !== null,
                ],
                request: $request,
            );

            return $patient;
        });
    }

    /** @param array<string, mixed> $data */
    public function updatePatient(User $actor, Patient $patient, array $data, Request $request): Patient
    {
        $this->assertClinic($actor, $patient->clinic_id);

        if ($patient->status === 'merged') {
            throw ValidationException::withMessages([
                'full_name' => 'Data pasien yang sudah digabungkan tidak dapat diubah.',
            ]);
        }

        $nik = $this->nullable($data['nik'] ?? null);

        return DB::transaction(function () use ($actor, $patient, $data, $nik, $request): Patient {
            if ($nik !== null) {
                $this->ensureUniqueNik($actor->clinic_id, $nik, $patient->id);
            }

            $oldValues = $patient->only(['full_name', 'sex', 'date_of_birth', 'address', 'status']);

            $patient->fill([
                'full_name' => trim((string) $data['full_name']),
                'preferred_name' => $this->nullable($data['preferred_name'] ?? null),
                'sex' => $this->nullable($data['sex'] ?? null),
                'date_of_birth' => $this->nullable($data['date_of_birth'] ?? null),
                'place_of_birth' => $this->nullable($data['place_of_birth'] ?? null),
                'marital_status' => $this->nullable($data['marital_status'] ?? null),
                'occupation' => $this->nullable($data['occupation'] ?? null),
                'blood_type' => $this->nullable($data['blood_type'] ?? null),
                'address' => $this->nullable($data['address'] ?? null),
                'city' => $this->nullable($data['city'] ?? null),
                'province' => $this->nullable($data['province'] ?? null),
                'postal_code' => $this->nullable($data['postal_code'] ?? null),
                'notes' => $this->nullable($data['notes'] ?? null),
                'updated_by' => $actor->id,
            ])->save();

            if ($nik !== null) {
                PatientIdentifier::query()->updateOrCreate(
                    [
                        'clinic_id' => $actor->clinic_id,
                        'patient_id' => $patient->id,
                        'identifier_type' => 'nik',
                    ],
                    [
                        'identifier_hash' => $this->hashIdentifier($nik),
                        'identifier_value_encrypted' => Crypt::encryptString($nik),
                        'is_primary' => true,
                        'verified_at' => now(),
                    ],
                );
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'patient',
                action: 'patient.updated',
                recordType: 'patients',
                recordId: $patient->id,
                oldValues: $oldValues,
                newValues: [
                    ...$patient->only(['full_name', 'sex', 'date_of_birth', 'address', 'status']),
                    'nik_updated' => $nik !== null,
                ],
                request: $request,
            );

            return $patient;
        });
    }

    /** @param array<string, mixed> $data */
    public function addContact(User $actor, Patient $patient, array $data, Request $request): PatientContact
    {
        $this->assertClinic($actor, $patient->clinic_id);

        $contact = PatientContact::query()->create([
            'clinic_id' => $actor->clinic_id,
            'patient_id' => $patient->id,
            'contact_type' => $data['contact_type'],
            'contact_name' => $this->nullable($data['contact_name'] ?? null),
            'contact_value' => trim((string) $data['contact_value']),
            'relationship' => $this->nullable($data['relationship'] ?? null),
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient.contact_added',
            recordType: 'patients',
            recordId: $patient->id,
            newValues: ['contact_type' => $contact->contact_type],
            request: $request,
        );

        return $contact;
    }

    public function deleteContact(User $actor, Patient $patient, PatientContact $contact, Request $request): void
    {
        $this->assertClinic($actor, $patient->clinic_id);
        if ($contact->patient_id !== $patient->id) {
            abort(404);
        }

        $contact->delete();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient.contact_removed',
            recordType: 'patients',
            recordId: $patient->id,
            oldValues: ['contact_type' => $contact->contact_type],
            request: $request,
        );
    }

    /** @param array<string, mixed> $data */
    public function addAllergy(User $actor, Patient $patient, array $data, Request $request): PatientAllergy
    {
        $this->assertClinic($actor, $patient->clinic_id);

        $allergy = PatientAllergy::query()->create([
            'clinic_id' => $actor->clinic_id,
            'patient_id' => $patient->id,
            'allergen' => trim((string) $data['allergen']),
            'reaction' => $this->nullable($data['reaction'] ?? null),
            'severity' => $this->nullable($data['severity'] ?? 'unknown'),
            'notes' => $this->nullable($data['notes'] ?? null),
            'recorded_by' => $actor->id,
            'recorded_at' => now(),
            'is_active' => true,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient.allergy_added',
            recordType: 'patients',
            recordId: $patient->id,
            newValues: ['allergen' => $allergy->allergen, 'severity' => $allergy->severity],
            request: $request,
        );

        return $allergy;
    }

    public function toggleAllergy(User $actor, Patient $patient, PatientAllergy $allergy, Request $request): PatientAllergy
    {
        $this->assertClinic($actor, $patient->clinic_id);
        if ($allergy->patient_id !== $patient->id) {
            abort(404);
        }

        $old = $allergy->is_active;
        $allergy->forceFill(['is_active' => ! $old])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient.allergy_toggled',
            recordType: 'patients',
            recordId: $patient->id,
            oldValues: ['allergen' => $allergy->allergen, 'is_active' => $old],
            newValues: ['allergen' => $allergy->allergen, 'is_active' => $allergy->is_active],
            request: $request,
        );

        return $allergy;
    }

    public function mergePatients(User $actor, Patient $source, Patient $target, string $reason, Request $request): Patient
    {
        $this->assertClinic($actor, $source->clinic_id);
        $this->assertClinic($actor, $target->clinic_id);

        if ($source->id === $target->id) {
            throw ValidationException::withMessages([
                'target_patient_id' => 'Pasien tujuan tidak boleh sama dengan pasien asal.',
            ]);
        }

        if ($source->status === 'merged') {
            throw ValidationException::withMessages([
                'target_patient_id' => 'Pasien asal sudah pernah digabungkan.',
            ]);
        }

        if ($target->status !== 'active') {
            throw ValidationException::withMessages([
                'target_patient_id' => 'Pasien tujuan harus berstatus aktif.',
            ]);
        }

        return DB::transaction(function () use ($actor, $source, $target, $reason, $request): Patient {
            $source->forceFill([
                'status' => 'merged',
                'merged_into_patient_id' => $target->id,
                'merged_at' => now(),
                'merged_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            // Salin kontak dan alergi aktif dari pasien duplikat ke pasien utama jika belum ada.
            foreach ($source->contacts as $contact) {
                $exists = PatientContact::query()
                    ->where('patient_id', $target->id)
                    ->where('contact_type', $contact->contact_type)
                    ->where('contact_value', $contact->contact_value)
                    ->exists();
                if (! $exists) {
                    PatientContact::query()->create([
                        'clinic_id' => $target->clinic_id,
                        'patient_id' => $target->id,
                        'contact_type' => $contact->contact_type,
                        'contact_name' => $contact->contact_name,
                        'contact_value' => $contact->contact_value,
                        'relationship' => $contact->relationship,
                        'is_primary' => false,
                    ]);
                }
            }

            foreach ($source->allergies()->where('is_active', true)->get() as $allergy) {
                $exists = PatientAllergy::query()
                    ->where('patient_id', $target->id)
                    ->where('allergen', $allergy->allergen)
                    ->where('is_active', true)
                    ->exists();
                if (! $exists) {
                    PatientAllergy::query()->create([
                        'clinic_id' => $target->clinic_id,
                        'patient_id' => $target->id,
                        'allergen' => $allergy->allergen,
                        'reaction' => $allergy->reaction,
                        'severity' => $allergy->severity,
                        'notes' => $allergy->notes,
                        'recorded_by' => $actor->id,
                        'recorded_at' => now(),
                        'is_active' => true,
                    ]);
                }
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'patient',
                action: 'patient.merged',
                recordType: 'patients',
                recordId: $source->id,
                oldValues: ['status' => 'active', 'patient_number' => $source->patient_number],
                newValues: [
                    'status' => 'merged',
                    'merged_into_patient_id' => $target->id,
                    'merged_into_patient_number' => $target->patient_number,
                ],
                reason: $reason,
                request: $request,
            );

            return $source;
        });
    }

    private function ensureUniqueNik(string $clinicId, string $nik, ?string $excludePatientId = null): void
    {
        $hash = $this->hashIdentifier($nik);
        $duplicate = PatientIdentifier::query()
            ->where('clinic_id', $clinicId)
            ->where('identifier_type', 'nik')
            ->where('identifier_hash', $hash)
            ->when($excludePatientId, fn ($query) => $query->where('patient_id', '!=', $excludePatientId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'nik' => 'NIK ini sudah terdaftar pada pasien lain di klinik ini.',
            ]);
        }
    }

    private function assertClinic(User $actor, string $recordClinicId): void
    {
        if ($actor->clinic_id !== $recordClinicId) {
            abort(403, 'Data pasien berada di luar cakupan klinik Anda.');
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
