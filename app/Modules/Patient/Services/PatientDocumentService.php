<?php

namespace App\Modules\Patient\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Patient\Models\DocumentAccessLog;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientDocument;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array{document_type: string, visit_id?: ?string, notes?: ?string} $meta */
    public function upload(User $actor, Patient $patient, UploadedFile $file, array $meta, ?Request $request = null): PatientDocument
    {
        if ($patient->clinic_id !== $actor->clinic_id) {
            abort(403, 'Data pasien berada di luar cakupan klinik Anda.');
        }

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString().($extension !== '' ? ".{$extension}" : '');
        $path = "patients/{$actor->clinic_id}/{$patient->id}/{$storedName}";
        $hash = hash_file('sha256', (string) $file->getRealPath()) ?: null;

        Storage::disk('private')->putFileAs("patients/{$actor->clinic_id}/{$patient->id}", $file, $storedName);

        $document = PatientDocument::query()->create([
            'clinic_id' => $actor->clinic_id,
            'patient_id' => $patient->id,
            'visit_id' => ! empty($meta['visit_id']) ? (string) $meta['visit_id'] : null,
            'document_type' => trim((string) $meta['document_type']),
            'original_filename' => basename($file->getClientOriginalName()),
            'storage_disk' => 'private',
            'file_path' => $path,
            'mime_type' => (string) $file->getMimeType(),
            'file_size_bytes' => (int) $file->getSize(),
            'sha256_hash' => $hash,
            'uploaded_by' => $actor->id,
            'uploaded_at' => now(),
            'notes' => $meta['notes'] ?? null,
        ]);

        $this->logAccess($document->id, $actor, 'upload', $request);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient_document.uploaded',
            recordType: 'patient_documents',
            recordId: $document->id,
            newValues: ['patient_id' => $patient->id, 'document_type' => $document->document_type, 'size_bytes' => $document->file_size_bytes],
            request: $request,
        );

        return $document;
    }

    public function download(User $actor, Patient $patient, PatientDocument $document, ?Request $request = null): StreamedResponse
    {
        $this->assertOwnership($actor, $patient, $document);
        $this->logAccess($document->id, $actor, 'download', $request);

        $disk = Storage::disk($document->storage_disk);

        /** @var FilesystemAdapter $disk */
        return $disk->download(
            $document->file_path,
            $document->original_filename
        );
    }

    public function delete(User $actor, Patient $patient, PatientDocument $document, ?Request $request = null): void
    {
        $this->assertOwnership($actor, $patient, $document);

        $document->forceFill(['deleted_at' => now()])->save();
        $this->logAccess($document->id, $actor, 'delete', $request);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'patient',
            action: 'patient_document.deleted',
            recordType: 'patient_documents',
            recordId: $document->id,
            newValues: ['patient_id' => $patient->id, 'deleted_at' => $document->deleted_at?->toIso8601String()],
            request: $request,
        );
    }

    private function assertOwnership(User $actor, Patient $patient, PatientDocument $document): void
    {
        if (
            $patient->clinic_id !== $actor->clinic_id
            || $document->clinic_id !== $actor->clinic_id
            || $document->patient_id !== $patient->id
            || $document->deleted_at !== null
        ) {
            abort(403, 'Dokumen pasien tidak tersedia atau berada di luar cakupan klinik Anda.');
        }
    }

    private function logAccess(string $documentId, User $actor, string $action, ?Request $request = null): void
    {
        $req = $request ?? request();

        DocumentAccessLog::query()->create([
            'document_id' => $documentId,
            'user_id' => $actor->id,
            'action' => $action,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'accessed_at' => now(),
        ]);
    }
}
