<?php

namespace App\Modules\Pharmacy\Contracts;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PharmacyPrescriptionContract
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
        private readonly VisitGateway $visitGateway,
    ) {}

    /** @return list<array{id: string, medicine_code: string, name: string, base_unit_id: string, unit_name: string, default_selling_price: float, available_stock: float}> */
    public function catalogWithStock(string $clinicId): array
    {
        $today = now()->toDateString();

        $stockByMedicine = DB::table('medicine_batches')
            ->where('clinic_id', $clinicId)
            ->where('status', 'available')
            ->where(function ($query) use ($today): void {
                $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today);
            })
            ->selectRaw('medicine_id, SUM(on_hand_quantity - reserved_quantity) as available_qty')
            ->groupBy('medicine_id')
            ->pluck('available_qty', 'medicine_id');

        return Medicine::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->with('baseUnit:id,unit_name')
            ->orderBy('name')
            ->get()
            ->map(fn (Medicine $medicine): array => [
                'id' => $medicine->id,
                'medicine_code' => $medicine->medicine_code,
                'name' => $medicine->name,
                'base_unit_id' => $medicine->base_unit_id,
                'unit_name' => $medicine->baseUnit?->unit_name ?? 'Unit',
                'default_selling_price' => (float) $medicine->default_selling_price,
                'available_stock' => max(0, (float) ($stockByMedicine->get($medicine->id, 0))),
            ])
            ->values()
            ->all();
    }

    /** @return list<array{id: string, prescription_number: string, status: string, prescribed_at: ?string, notes: ?string, items: list<array<string, mixed>>}> */
    public function prescriptionsForVisit(string $clinicId, string $visitId): array
    {
        return Prescription::query()
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visitId)
            ->with(['items.medicine:id,name', 'items.unit:id,unit_name'])
            ->orderByDesc('prescribed_at')
            ->get()
            ->map(fn (Prescription $rx): array => [
                'id' => $rx->id,
                'prescription_number' => $rx->prescription_number,
                'status' => $rx->status,
                'prescribed_at' => $rx->prescribed_at?->toIso8601String(),
                'notes' => $rx->notes,
                'items' => $rx->items->map(fn (PrescriptionItem $item): array => [
                    'id' => $item->id,
                    'medicine_name' => $item->medicine?->name ?? 'Obat',
                    'unit_name' => $item->unit?->unit_name ?? 'Unit',
                    'quantity_prescribed' => (float) $item->quantity_prescribed,
                    'quantity_dispensed' => (float) $item->quantity_dispensed,
                    'dosage' => $item->dosage,
                    'frequency' => $item->frequency,
                    'duration' => $item->duration,
                    'instructions' => $item->instructions,
                    'status' => $item->status,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Keputusan owner B.3: pembuatan resep TIDAK mengurangi stok obat.
     * Stok hanya berkurang saat penyerahan (dispensing) di unit Farmasi.
     *
     * @param  array{visit_id: string, notes?: ?string, items: list<array<string, mixed>>}  $data
     */
    public function createPrescriptionForVisit(User $actor, array $data, ?Request $request = null): Prescription
    {
        $visit = Visit::query()
            ->where('clinic_id', $actor->clinic_id)
            ->findOrFail($data['visit_id']);

        if (empty($data['items'])) {
            throw ValidationException::withMessages([
                'items' => 'Resep minimal harus berisi satu obat.',
            ]);
        }

        return DB::transaction(function () use ($actor, $visit, $data, $request): Prescription {
            $prefix = 'RX-'.now()->format('Ymd').'-';
            $rxNumber = $this->numberGenerator->next('prescriptions', 'prescription_number', $actor->clinic_id, $prefix);

            $prescription = Prescription::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'prescription_number' => $rxNumber,
                'prescribed_by' => $actor->id,
                'status' => 'queued',
                'prescribed_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $row) {
                $medicine = Medicine::query()
                    ->where('clinic_id', $actor->clinic_id)
                    ->where('is_active', true)
                    ->findOrFail($row['medicine_id']);

                PrescriptionItem::query()->create([
                    'prescription_id' => $prescription->id,
                    'medicine_id' => $medicine->id,
                    'quantity_prescribed' => (float) $row['quantity_prescribed'],
                    'unit_id' => ! empty($row['unit_id']) ? (string) $row['unit_id'] : $medicine->base_unit_id,
                    'dosage' => $row['dosage'] ?? null,
                    'frequency' => $row['frequency'] ?? null,
                    'duration' => $row['duration'] ?? null,
                    'instructions' => $row['instructions'] ?? null,
                    'quantity_dispensed' => 0,
                    'status' => 'pending',
                ]);
            }

            if ($visit->status === 'ready_to_close') {
                $this->visitGateway->transitionStatus(
                    $actor->clinic_id,
                    $visit->id,
                    'follow_up_required',
                    $actor,
                    "Resep {$rxNumber} menunggu penyerahan farmasi",
                );
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'prescription.created',
                recordType: 'prescriptions',
                recordId: $prescription->id,
                newValues: ['prescription_number' => $rxNumber, 'visit_id' => $visit->id, 'status' => 'queued'],
                request: $request,
            );

            return $prescription;
        });
    }
}
