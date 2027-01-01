<?php

namespace App\Modules\Pharmacy\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Pharmacy\Models\Dispensing;
use App\Modules\Pharmacy\Models\DispensingItem;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispensingService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
        private readonly VisitGateway $visitGateway,
    ) {}

    /**
     * Penyerahan obat atomik (FEFO + lockForUpdate urut id untuk mencegah deadlock & stok negatif).
     *
     * @param  array{notes?: ?string, items: list<array{prescription_item_id: string, medicine_batch_id?: ?string, quantity_dispensed: float|int|string, mark_unavailable?: bool}>}  $data
     */
    public function dispense(User $actor, Prescription $prescription, array $data, ?Request $request = null): ?Dispensing
    {
        if ($prescription->clinic_id !== $actor->clinic_id) {
            abort(403, 'Resep berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $prescription, $data, $request): ?Dispensing {
            $lockedRx = Prescription::query()
                ->whereKey($prescription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedRx->status, ['dispensed', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'prescription' => 'Resep ini sudah selesai diserahkan atau telah dibatalkan.',
                ]);
            }

            $rxItems = PrescriptionItem::query()
                ->where('prescription_id', $lockedRx->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $today = now()->toDateString();
            $requestedLines = $data['items'] ?? [];
            $dispenseLines = [];
            $batchDemand = [];

            foreach ($requestedLines as $line) {
                $itemId = (string) ($line['prescription_item_id'] ?? '');
                /** @var PrescriptionItem|null $rxItem */
                $rxItem = $rxItems->get($itemId);
                if (! $rxItem) {
                    throw ValidationException::withMessages(['items' => 'Item resep tidak ditemukan.']);
                }

                if (! empty($line['mark_unavailable'])) {
                    $rxItem->forceFill(['status' => 'unavailable'])->save();
                    continue;
                }

                $qty = (float) ($line['quantity_dispensed'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $remaining = round($rxItem->quantity_prescribed - $rxItem->quantity_dispensed, 3);
                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah serah melebihi sisa resep ({$remaining}).",
                    ]);
                }

                $batchId = (string) ($line['medicine_batch_id'] ?? '');
                if ($batchId === '') {
                    throw ValidationException::withMessages([
                        'items' => 'Pilih batch obat yang akan diserahkan untuk setiap item dengan jumlah > 0.',
                    ]);
                }

                $batchDemand[$batchId] = round(($batchDemand[$batchId] ?? 0) + $qty, 3);
                $dispenseLines[] = [
                    'rx_item' => $rxItem,
                    'batch_id' => $batchId,
                    'qty' => $qty,
                ];
            }

            $dispensing = null;

            if (count($dispenseLines) > 0) {
                // Lock batch urut id agar bebas deadlock pada transaksi konkuren
                $batchIds = array_keys($batchDemand);
                sort($batchIds);

                $lockedBatches = MedicineBatch::query()
                    ->where('clinic_id', $actor->clinic_id)
                    ->whereIn('id', $batchIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($batchDemand as $batchId => $requiredQty) {
                    /** @var MedicineBatch|null $batch */
                    $batch = $lockedBatches->get($batchId);
                    if (! $batch) {
                        throw ValidationException::withMessages(['items' => 'Batch obat tidak ditemukan di klinik ini.']);
                    }
                    if ($batch->status !== 'available') {
                        throw ValidationException::withMessages([
                            'items' => "Batch {$batch->batch_number} tidak tersedia untuk diserahkan (status: {$batch->status}).",
                        ]);
                    }
                    if ($batch->expiry_date !== null && $batch->expiry_date->toDateString() < $today) {
                        throw ValidationException::withMessages([
                            'items' => "Batch {$batch->batch_number} sudah kedaluwarsa dan tidak boleh diserahkan.",
                        ]);
                    }

                    $available = round($batch->on_hand_quantity - $batch->reserved_quantity, 3);
                    if ($requiredQty > $available) {
                        throw ValidationException::withMessages([
                            'items' => "Stok batch {$batch->batch_number} tidak mencukupi (tersedia: {$available}, diminta: {$requiredQty}).",
                        ]);
                    }
                }

                $medicineIds = collect($dispenseLines)->pluck('rx_item.medicine_id')->unique()->values()->all();
                $medicines = Medicine::query()->whereIn('id', $medicineIds)->get()->keyBy('id');

                $prefix = 'DSP-'.now()->format('Ymd').'-';
                $dispensingNumber = $this->numberGenerator->next('dispensings', 'dispensing_number', $actor->clinic_id, $prefix);

                $dispensing = Dispensing::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'prescription_id' => $lockedRx->id,
                    'dispensing_number' => $dispensingNumber,
                    'status' => 'dispensed',
                    'dispensed_by' => $actor->id,
                    'dispensed_at' => now(),
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($dispenseLines as $line) {
                    /** @var PrescriptionItem $rxItem */
                    $rxItem = $line['rx_item'];
                    /** @var MedicineBatch $batch */
                    $batch = $lockedBatches->get($line['batch_id']);
                    if ($batch->medicine_id !== $rxItem->medicine_id) {
                        throw ValidationException::withMessages([
                            'items' => "Batch {$batch->batch_number} tidak sesuai dengan obat pada resep.",
                        ]);
                    }

                    /** @var Medicine|null $medicine */
                    $medicine = $medicines->get($rxItem->medicine_id);
                    $qty = (float) $line['qty'];
                    $priceSnapshot = round((float) ($medicine?->default_selling_price ?? 0), 0);

                    DispensingItem::query()->create([
                        'dispensing_id' => $dispensing->id,
                        'prescription_item_id' => $rxItem->id,
                        'medicine_id' => $rxItem->medicine_id,
                        'medicine_batch_id' => $batch->id,
                        'unit_id' => $rxItem->unit_id,
                        'quantity_dispensed' => $qty,
                        'unit_price_snapshot' => $priceSnapshot,
                    ]);

                    $after = round($batch->on_hand_quantity - $qty, 3);
                    $batch->forceFill([
                        'on_hand_quantity' => $after,
                        'status' => $after <= 0 ? 'depleted' : $batch->status,
                    ])->save();

                    StockMovement::query()->create([
                        'clinic_id' => $actor->clinic_id,
                        'medicine_id' => $rxItem->medicine_id,
                        'medicine_batch_id' => $batch->id,
                        'movement_type' => 'dispensing',
                        'quantity_delta' => -$qty,
                        'quantity_after' => $after,
                        'source_type' => 'dispensings',
                        'source_id' => $dispensing->id,
                        'reason' => "Penyerahan resep {$lockedRx->prescription_number} ({$dispensingNumber})",
                        'performed_by' => $actor->id,
                        'occurred_at' => now(),
                    ]);

                    $newDispensed = round($rxItem->quantity_dispensed + $qty, 3);
                    $rxItem->forceFill([
                        'quantity_dispensed' => $newDispensed,
                        'status' => $newDispensed >= $rxItem->quantity_prescribed ? 'dispensed' : 'partially_dispensed',
                    ])->save();
                }
            }

            // Recompute overall prescription status
            $freshItems = PrescriptionItem::query()->where('prescription_id', $lockedRx->id)->get();
            $allTerminal = $freshItems->every(fn (PrescriptionItem $item): bool => in_array($item->status, ['dispensed', 'unavailable', 'cancelled'], true));
            $anyDispensed = $freshItems->contains(fn (PrescriptionItem $item): bool => $item->quantity_dispensed > 0);

            $nextRxStatus = $lockedRx->status;
            if ($allTerminal) {
                $nextRxStatus = 'dispensed';
            } elseif ($anyDispensed) {
                $nextRxStatus = 'partially_dispensed';
            }

            $lockedRx->forceFill(['status' => $nextRxStatus])->save();

            if ($dispensing && $nextRxStatus === 'partially_dispensed') {
                $dispensing->forceFill(['status' => 'partially_dispensed'])->save();
            }

            // Transition visit from follow_up_required -> ready_to_close if all prescriptions done & doctor note signed
            if ($nextRxStatus === 'dispensed') {
                $hasOtherPending = DB::table('prescriptions')
                    ->where('clinic_id', $actor->clinic_id)
                    ->where('visit_id', $lockedRx->visit_id)
                    ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
                    ->exists();

                $hasSignedDoctorNote = DB::table('medical_records')
                    ->where('clinic_id', $actor->clinic_id)
                    ->where('visit_id', $lockedRx->visit_id)
                    ->where('record_type', 'doctor_note')
                    ->where('status', 'signed')
                    ->exists();

                $visitStatus = DB::table('visits')->where('id', $lockedRx->visit_id)->value('status');
                if (! $hasOtherPending && $hasSignedDoctorNote && $visitStatus === 'follow_up_required') {
                    $this->visitGateway->transitionStatus(
                        $actor->clinic_id,
                        $lockedRx->visit_id,
                        'ready_to_close',
                        $actor,
                        'Seluruh resep obat telah diserahkan oleh farmasi',
                    );
                }
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'prescription.dispensed',
                recordType: 'prescriptions',
                recordId: $lockedRx->id,
                newValues: [
                    'prescription_status' => $nextRxStatus,
                    'dispensing_number' => $dispensing?->dispensing_number,
                ],
                request: $request,
            );

            return $dispensing;
        });
    }
}
