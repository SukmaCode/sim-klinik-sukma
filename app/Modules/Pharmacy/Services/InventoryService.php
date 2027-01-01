<?php

namespace App\Modules\Pharmacy\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function createUnit(User $actor, array $data): Unit
    {
        return Unit::query()->firstOrCreate(
            [
                'clinic_id' => $actor->clinic_id,
                'unit_code' => strtoupper(trim((string) $data['unit_code'])),
            ],
            [
                'unit_name' => trim((string) $data['unit_name']),
                'is_active' => true,
            ],
        );
    }

    /** @param array<string, mixed> $data */
    public function createMedicine(User $actor, array $data, ?Request $request = null): Medicine
    {
        $medicine = Medicine::query()->create([
            'clinic_id' => $actor->clinic_id,
            'medicine_code' => strtoupper(trim((string) $data['medicine_code'])),
            'name' => trim((string) $data['name']),
            'generic_name' => $data['generic_name'] ?? null,
            'brand_name' => $data['brand_name'] ?? null,
            'dosage_form' => $data['dosage_form'] ?? null,
            'strength' => $data['strength'] ?? null,
            'base_unit_id' => (string) $data['base_unit_id'],
            'minimum_stock' => (float) ($data['minimum_stock'] ?? 0),
            'default_selling_price' => round((float) ($data['default_selling_price'] ?? 0), 0),
            'is_prescription' => (bool) ($data['is_prescription'] ?? true),
            'is_active' => true,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'pharmacy',
            action: 'medicine.created',
            recordType: 'medicines',
            recordId: $medicine->id,
            newValues: ['medicine_code' => $medicine->medicine_code, 'name' => $medicine->name, 'default_selling_price' => $medicine->default_selling_price],
            request: $request,
        );

        return $medicine;
    }

    /** @param array<string, mixed> $data */
    public function updateMedicine(User $actor, Medicine $medicine, array $data, ?Request $request = null): Medicine
    {
        if ($medicine->clinic_id !== $actor->clinic_id) {
            abort(403, 'Obat berada di luar cakupan klinik Anda.');
        }

        $oldValues = [
            'name' => $medicine->name,
            'default_selling_price' => $medicine->default_selling_price,
            'minimum_stock' => $medicine->minimum_stock,
            'is_active' => $medicine->is_active,
        ];

        $medicine->forceFill([
            'name' => trim((string) $data['name']),
            'generic_name' => $data['generic_name'] ?? null,
            'dosage_form' => $data['dosage_form'] ?? null,
            'strength' => $data['strength'] ?? null,
            'minimum_stock' => (float) ($data['minimum_stock'] ?? $medicine->minimum_stock),
            'default_selling_price' => round((float) ($data['default_selling_price'] ?? $medicine->default_selling_price), 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $medicine->is_active,
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'pharmacy',
            action: 'medicine.updated',
            recordType: 'medicines',
            recordId: $medicine->id,
            oldValues: $oldValues,
            newValues: [
                'name' => $medicine->name,
                'default_selling_price' => $medicine->default_selling_price,
                'minimum_stock' => $medicine->minimum_stock,
                'is_active' => $medicine->is_active,
            ],
            request: $request,
        );

        return $medicine;
    }

    /** @param array<string, mixed> $data */
    public function receiveBatch(User $actor, array $data, ?Request $request = null): MedicineBatch
    {
        $medicine = Medicine::query()
            ->where('clinic_id', $actor->clinic_id)
            ->findOrFail($data['medicine_id']);

        $qty = (float) $data['quantity'];
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah penerimaan harus lebih dari nol.']);
        }

        return DB::transaction(function () use ($actor, $medicine, $data, $qty, $request): MedicineBatch {
            $batchNumber = strtoupper(trim((string) $data['batch_number']));

            $batch = MedicineBatch::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where('medicine_id', $medicine->id)
                ->where('batch_number', $batchNumber)
                ->lockForUpdate()
                ->first();

            if ($batch) {
                $after = round($batch->on_hand_quantity + $qty, 3);
                $batch->forceFill([
                    'on_hand_quantity' => $after,
                    'unit_cost' => (float) ($data['unit_cost'] ?? $batch->unit_cost),
                    'expiry_date' => $data['expiry_date'] ?? $batch->expiry_date,
                    'status' => $batch->status === 'depleted' ? 'available' : $batch->status,
                ])->save();
            } else {
                $after = $qty;
                $batch = MedicineBatch::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'medicine_id' => $medicine->id,
                    'batch_number' => $batchNumber,
                    'expiry_date' => ! empty($data['expiry_date']) ? $data['expiry_date'] : null,
                    'received_date' => ! empty($data['received_date']) ? $data['received_date'] : now()->toDateString(),
                    'unit_cost' => (float) ($data['unit_cost'] ?? 0),
                    'on_hand_quantity' => $after,
                    'reserved_quantity' => 0,
                    'status' => 'available',
                ]);
            }

            $movementType = (string) ($data['movement_type'] ?? 'purchase_receipt');

            StockMovement::query()->create([
                'clinic_id' => $actor->clinic_id,
                'medicine_id' => $medicine->id,
                'medicine_batch_id' => $batch->id,
                'movement_type' => $movementType,
                'quantity_delta' => $qty,
                'quantity_after' => $after,
                'source_type' => 'manual_batch_receipt',
                'source_id' => $batch->id,
                'reason' => $data['notes'] ?? 'Penerimaan stok batch',
                'performed_by' => $actor->id,
                'occurred_at' => now(),
            ]);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'inventory.batch_received',
                recordType: 'medicine_batches',
                recordId: $batch->id,
                newValues: ['batch_number' => $batchNumber, 'quantity_added' => $qty, 'quantity_after' => $after],
                request: $request,
            );

            return $batch;
        });
    }

    /** @param array<string, mixed> $data */
    public function adjustBatchStock(User $actor, MedicineBatch $batch, array $data, ?Request $request = null): MedicineBatch
    {
        if ($batch->clinic_id !== $actor->clinic_id) {
            abort(403, 'Batch obat berada di luar cakupan klinik Anda.');
        }

        $delta = (float) $data['quantity_delta'];
        if ($delta == 0.0) {
            throw ValidationException::withMessages(['quantity_delta' => 'Jumlah penyesuaian tidak boleh nol.']);
        }

        return DB::transaction(function () use ($actor, $batch, $data, $delta, $request): MedicineBatch {
            $locked = MedicineBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $after = round($locked->on_hand_quantity + $delta, 3);

            if ($after < $locked->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity_delta' => 'Stok akhir tidak boleh kurang dari jumlah yang sedang dicadangkan atau bernilai negatif.',
                ]);
            }

            $movementType = (string) ($data['movement_type'] ?? ($delta > 0 ? 'adjustment_in' : 'adjustment_out'));
            $newStatus = $locked->status;
            if ($movementType === 'expired') {
                $newStatus = 'expired';
            } elseif ($after <= 0) {
                $newStatus = 'depleted';
            } elseif ($after > 0 && $locked->status === 'depleted') {
                $newStatus = 'available';
            }

            $oldQty = $locked->on_hand_quantity;
            $locked->forceFill([
                'on_hand_quantity' => $after,
                'status' => $newStatus,
            ])->save();

            StockMovement::query()->create([
                'clinic_id' => $actor->clinic_id,
                'medicine_id' => $locked->medicine_id,
                'medicine_batch_id' => $locked->id,
                'movement_type' => $movementType,
                'quantity_delta' => $delta,
                'quantity_after' => $after,
                'source_type' => 'manual_adjustment',
                'source_id' => $locked->id,
                'reason' => (string) $data['reason'],
                'performed_by' => $actor->id,
                'occurred_at' => now(),
            ]);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'inventory.stock_adjusted',
                recordType: 'medicine_batches',
                recordId: $locked->id,
                oldValues: ['on_hand_quantity' => $oldQty],
                newValues: ['on_hand_quantity' => $after, 'delta' => $delta, 'movement_type' => $movementType],
                reason: (string) $data['reason'],
                request: $request,
            );

            return $locked;
        });
    }

    /**
     * Urutan FEFO MySQL: NULL expiry_date selalu paling belakang.
     *
     * @return list<array{id: string, batch_number: string, expiry_date: ?string, received_date: string, available_quantity: float, on_hand_quantity: float, days_to_expiry: ?int, expiring_soon: bool, status: string}>
     */
    public function fefoBatchesForMedicine(string $clinicId, string $medicineId): array
    {
        $today = now()->startOfDay();

        return MedicineBatch::query()
            ->where('clinic_id', $clinicId)
            ->where('medicine_id', $medicineId)
            ->where('status', 'available')
            ->whereColumn('on_hand_quantity', '>', 'reserved_quantity')
            ->where(function ($query) use ($today): void {
                $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today->toDateString());
            })
            ->orderByRaw('expiry_date IS NULL ASC, expiry_date ASC, received_date ASC')
            ->get()
            ->map(function (MedicineBatch $batch) use ($today): array {
                $days = $batch->expiry_date ? (int) $today->diffInDays($batch->expiry_date->startOfDay(), false) : null;

                return [
                    'id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'received_date' => $batch->received_date->toDateString(),
                    'available_quantity' => round($batch->on_hand_quantity - $batch->reserved_quantity, 3),
                    'on_hand_quantity' => (float) $batch->on_hand_quantity,
                    'days_to_expiry' => $days,
                    'expiring_soon' => $days !== null && $days <= 90,
                    'status' => $batch->status,
                ];
            })
            ->values()
            ->all();
    }
}
