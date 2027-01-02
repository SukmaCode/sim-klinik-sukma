<?php

namespace App\Modules\Patient\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientDocument;
use App\Modules\Patient\Services\PatientDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentController extends Controller
{
    public function __construct(
        private readonly PatientDocumentService $documentService,
    ) {}

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_type' => ['required', 'string', 'max:60'],
            'visit_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->documentService->upload($request->user(), $patient, $request->file('file'), $validated, $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Berkas digital pasien berhasil diunggah ke penyimpanan privat.');
    }

    public function download(Request $request, Patient $patient, PatientDocument $document): StreamedResponse
    {
        return $this->documentService->download($request->user(), $patient, $document, $request);
    }

    public function destroy(Request $request, Patient $patient, PatientDocument $document): RedirectResponse
    {
        $this->documentService->delete($request->user(), $patient, $document, $request);

        return redirect()->route('patients.show', $patient->id)
            ->with('success', 'Berkas digital pasien telah dihapus.');
    }
}
