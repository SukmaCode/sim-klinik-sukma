<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Contracts\PharmacyPrescriptionContract;
use App\Modules\Pharmacy\Http\Requests\DispensePrescriptionRequest;
use App\Modules\Pharmacy\Http\Requests\StorePrescriptionRequest;
use App\Modules\Pharmacy\Models\Dispensing;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Services\DispensingService;
use App\Modules\Pharmacy\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PharmacyPrescriptionController extends Controller
{
    public function __construct(
        private readonly PharmacyPrescriptionContract $prescriptionContract,
        private readonly DispensingService $dispensingService,
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $selectedId = (string) $request->query('prescription_id', '');
        $statusFilter = (string) $request->query('status', 'active');

        $prescriptions = Prescription::query()
            ->where('clinic_id', $clinicId)
            ->when($statusFilter === 'active', fn ($q) => $q->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed']))
            ->when($statusFilter === 'done', fn ($q) => $q->where('status', 'dispensed'))
            ->with([
                'prescriber:id,name',
                'items.medicine:id,name,medicine_code,default_selling_price',
                'items.unit:id,unit_name',
                'dispensings.dispenser:id,name',
                'dispensings.items.medicine:id,name',
            ])
            ->orderByDesc('prescribed_at')
            ->limit(100)
            ->get();

        $patientIds = $prescriptions->pluck('patient_id')->unique()->values()->all();
        $visitIds = $prescriptions->pluck('visit_id')->unique()->values()->all();

        $patientsMap = count($patientIds) > 0
            ? DB::table('patients')->whereIn('id', $patientIds)->get(['id', 'patient_number', 'full_name'])->keyBy('id')
            : collect();

        $visitsMap = count($visitIds) > 0
            ? DB::table('visits')->whereIn('id', $visitIds)->get(['id', 'visit_number', 'status'])->keyBy('id')
            : collect();

        $allergyMap = count($patientIds) > 0
            ? DB::table('patient_allergies')
                ->whereIn('patient_id', $patientIds)
                ->where('is_active', true)
                ->get(['patient_id', 'allergen'])
                ->groupBy('patient_id')
                ->map(fn ($group) => $group->pluck('allergen')->values()->all())
            : collect();

        $queueRows = $prescriptions->map(function (Prescription $rx) use ($patientsMap, $visitsMap, $allergyMap): array {
            $patient = $patientsMap->get($rx->patient_id);
            $visit = $visitsMap->get($rx->visit_id);

            return [
                'id' => $rx->id,
                'prescription_number' => $rx->prescription_number,
                'visit_id' => $rx->visit_id,
                'visit_number' => $visit?->visit_number ?? '-',
                'patient_id' => $rx->patient_id,
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'allergies' => $allergyMap->get($rx->patient_id, []),
                'prescriber_name' => $rx->prescriber?->name ?? 'Dokter',
                'status' => $rx->status,
                'prescribed_at' => $rx->prescribed_at?->toIso8601String(),
                'notes' => $rx->notes,
                'item_count' => $rx->items->count(),
            ];
        })->values();

        $selected = $selectedId !== ''
            ? $prescriptions->firstWhere('id', $selectedId)
            : $prescriptions->first();

        $selectedDetail = null;
        if ($selected) {
            $patient = $patientsMap->get($selected->patient_id);
            $visit = $visitsMap->get($selected->visit_id);

            $selectedDetail = [
                'id' => $selected->id,
                'prescription_number' => $selected->prescription_number,
                'visit_id' => $selected->visit_id,
                'visit_number' => $visit?->visit_number ?? '-',
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'allergies' => $allergyMap->get($selected->patient_id, []),
                'prescriber_name' => $selected->prescriber?->name ?? 'Dokter',
                'status' => $selected->status,
                'prescribed_at' => $selected->prescribed_at?->toIso8601String(),
                'notes' => $selected->notes,
                'items' => $selected->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'medicine_id' => $item->medicine_id,
                    'medicine_name' => $item->medicine?->name ?? 'Obat',
                    'unit_name' => $item->unit?->unit_name ?? 'Unit',
                    'unit_price' => (float) ($item->medicine?->default_selling_price ?? 0),
                    'quantity_prescribed' => (float) $item->quantity_prescribed,
                    'quantity_dispensed' => (float) $item->quantity_dispensed,
                    'remaining_quantity' => max(0, round((float) $item->quantity_prescribed - (float) $item->quantity_dispensed, 3)),
                    'dosage' => $item->dosage,
                    'frequency' => $item->frequency,
                    'duration' => $item->duration,
                    'instructions' => $item->instructions,
                    'status' => $item->status,
                    'batches' => $this->inventoryService->fefoBatchesForMedicine($clinicId, $item->medicine_id),
                ])->values()->all(),
                'dispensings' => $selected->dispensings->map(fn (Dispensing $dsp): array => [
                    'id' => $dsp->id,
                    'dispensing_number' => $dsp->dispensing_number,
                    'status' => $dsp->status,
                    'dispenser_name' => $dsp->dispenser?->name ?? '-',
                    'dispensed_at' => $dsp->dispensed_at?->toIso8601String(),
                    'cancellation_reason' => $dsp->cancellation_reason,
                    'items' => $dsp->items->map(fn ($di): array => [
                        'medicine_name' => $di->medicine?->name ?? '-',
                        'quantity_dispensed' => (float) $di->quantity_dispensed,
                    ])->values()->all(),
                ])->values()->all(),
            ];
        }

        return Inertia::render('Pharmacy::PharmacyQueue', [
            'statusFilter' => $statusFilter,
            'queue' => $queueRows,
            'selected' => $selectedDetail,
            'canDispense' => $request->user()->hasPermission('prescriptions.dispense'),
        ]);
    }

    public function storePrescription(StorePrescriptionRequest $request): RedirectResponse
    {
        $prescription = $this->prescriptionContract->createPrescriptionForVisit(
            $request->user(),
            $request->validated(),
            $request,
        );

        return back()->with('success', "Resep {$prescription->prescription_number} berhasil dikirim ke antrean farmasi.");
    }

    public function dispense(DispensePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $dispensing = $this->dispensingService->dispense(
            $request->user(),
            $prescription,
            $request->validated(),
            $request,
        );

        $message = $dispensing
            ? "Penyerahan obat {$dispensing->dispensing_number} berhasil dicatat dan stok batch telah diperbarui."
            : 'Status item resep berhasil diperbarui.';

        return redirect()->route('pharmacy.index', ['prescription_id' => $prescription->id])
            ->with('success', $message);
    }

    public function cancelDispensing(Request $request, Dispensing $dispensing): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->dispensingService->cancelDispensing($request->user(), $dispensing, (string) $validated['reason'], $request);

        return redirect()->route('pharmacy.index', ['prescription_id' => $dispensing->prescription_id])
            ->with('success', "Penyerahan {$dispensing->dispensing_number} dibatalkan dan stok dikembalikan ke batch asal.");
    }
}
