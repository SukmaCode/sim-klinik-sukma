<?php

namespace App\Modules\Pharmacy\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\StockOpname;
use App\Modules\Pharmacy\Models\StockOpnameItem;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createOpname(User $actor, ?string $notes = null, ?Request $request = null): StockOpname
    {
        return DB::transaction(function () use ($actor, $notes, $request): StockOpname {
            $batches = MedicineBatch::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where(function ($query): void {
                    $query->where('status', 'available')->orWhere('on_hand_quantity', '>', 0);
                })
                ->orderBy('medicine_id')
                ->orderBy('batch_number')
                ->get();

            if ($batches->isEmpty()) {
                throw ValidationException::withMessages(['opname' => 'Belum ada batch obat aktif untuk dilakukan stok opname.']);
            }

            $prefix = 'SO-'.now()->format('Ymd').'-';
            $opnameNumber = $this->numberGenerator->next('stock_opnames', 'opname_number', $actor->clinic_id, $prefix);

            $opname = StockOpname::query()->create([
                'clinic_id' => $actor->clinic_id,
                'opname_number' => $opnameNumber,
                'status' => 'counting',
                'counted_at' => now(),
                'counted_by' => $actor->id,
                'notes' => $notes,
            ]);

            foreach ($batches as $batch) {
                StockOpnameItem::query()->create([
                    'stock_opname_id' => $opname->id,
                    'medicine_id' => $batch->medicine_id,
                    'medicine_batch_id' => $batch->id,
                    'system_quantity' => $batch->on_hand_quantity,
                    'counted_quantity' => $batch->on_hand_quantity,
                ]);
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'inventory.stock_opname_created',
                recordType: 'stock_opnames',
                recordId: $opname->id,
                newValues: ['opname_number' => $opnameNumber, 'batch_count' => $batches->count()],
                request: $request,
            );

            return $opname->load('items');
        });
    }

    /** @param list<array{id: string, counted_quantity: float|int|string, notes?: ?string}> $items */
    public function submitCounts(User $actor, StockOpname $opname, array $items, ?Request $request = null): StockOpname
    {
        if ($opname->clinic_id !== $actor->clinic_id) {
            abort(403, 'Stok opname berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $opname, $items, $request): StockOpname {
            $locked = StockOpname::query()->whereKey($opname->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['draft', 'counting', 'pending_approval'], true)) {
                throw ValidationException::withMessages(['opname' => 'Stok opname yang sudah disetujui atau dibatalkan tidak dapat diubah.']);
            }

            $existingItems = StockOpnameItem::query()->where('stock_opname_id', $locked->id)->get()->keyBy('id');

            foreach ($items as $row) {
                /** @var StockOpnameItem|null $item */
                $item = $existingItems->get($row['id'] ?? '');
                if (! $item) {
                    continue;
                }

                $item->forceFill([
                    'counted_quantity' => max(0, round((float) $row['counted_quantity'], 3)),
                    'notes' => $row['notes'] ?? null,
                ])->save();
            }

            $locked->forceFill([
                'status' => 'pending_approval',
                'counted_by' => $actor->id,
                'counted_at' => now(),
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'inventory.stock_opname_submitted',
                recordType: 'stock_opnames',
                recordId: $locked->id,
                newValues: ['opname_number' => $locked->opname_number, 'status' => 'pending_approval'],
                request: $request,
            );

            return $locked->load('items');
        });
    }

    public function approveOpname(User $actor, StockOpname $opname, ?Request $request = null): StockOpname
    {
        if ($opname->clinic_id !== $actor->clinic_id) {
            abort(403, 'Stok opname berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $opname, $request): StockOpname {
            $locked = StockOpname::query()->whereKey($opname->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages(['opname' => 'Hanya stok opname berstatus menunggu persetujuan yang dapat disetujui.']);
            }

            $items = StockOpnameItem::query()->where('stock_opname_id', $locked->id)->get();
            $batchIds = $items->pluck('medicine_batch_id')->unique()->sort()->values()->all();

            $batches = MedicineBatch::query()
                ->where('clinic_id', $actor->clinic_id)
                ->whereIn('id', $batchIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $adjustedCount = 0;

            foreach ($items as $item) {
                /** @var MedicineBatch|null $batch */
                $batch = $batches->get($item->medicine_batch_id);
                if (! $batch) {
                    continue;
                }

                if ($item->counted_quantity < $batch->reserved_quantity) {
                    throw ValidationException::withMessages([
                        'opname' => "Jumlah fisik batch {$batch->batch_number} lebih kecil dari jumlah yang dicadangkan.",
                    ]);
                }

                $delta = round($item->counted_quantity - $batch->on_hand_quantity, 3);
                if ($delta == 0.0) {
                    continue;
                }

                $nextStatus = $item->counted_quantity <= 0
                    ? 'depleted'
                    : ($batch->status === 'depleted' ? 'available' : $batch->status);

                $batch->forceFill([
                    'on_hand_quantity' => $item->counted_quantity,
                    'status' => $nextStatus,
                ])->save();

                StockMovement::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'medicine_id' => $item->medicine_id,
                    'medicine_batch_id' => $batch->id,
                    'movement_type' => 'stock_opname',
                    'quantity_delta' => $delta,
                    'quantity_after' => $item->counted_quantity,
                    'source_type' => 'stock_opnames',
                    'source_id' => $locked->id,
                    'reason' => "Penyesuaian stok opname {$locked->opname_number}",
                    'performed_by' => $actor->id,
                    'occurred_at' => now(),
                ]);

                $adjustedCount++;
            }

            $locked->forceFill([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'inventory.stock_opname_approved',
                recordType: 'stock_opnames',
                recordId: $locked->id,
                newValues: ['opname_number' => $locked->opname_number, 'adjusted_batches' => $adjustedCount],
                request: $request,
            );

            return $locked->load('items');
        });
    }
}
