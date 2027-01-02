<?php

namespace App\Modules\Pharmacy\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Pharmacy\Models\GoodsReceipt;
use App\Modules\Pharmacy\Models\GoodsReceiptItem;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\PurchaseOrder;
use App\Modules\Pharmacy\Models\PurchaseOrderItem;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\Supplier;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcurementService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveSupplier(User $actor, array $data, ?Supplier $supplier = null, ?Request $request = null): Supplier
    {
        if ($supplier && $supplier->clinic_id !== $actor->clinic_id) {
            abort(403, 'Supplier berada di luar cakupan klinik Anda.');
        }

        $payload = [
            'clinic_id' => $actor->clinic_id,
            'supplier_code' => strtoupper(trim((string) $data['supplier_code'])),
            'name' => trim((string) $data['name']),
            'contact_name' => $data['contact_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];

        $saved = $supplier
            ? tap($supplier)->forceFill($payload)->save()
            : Supplier::query()->create($payload);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'pharmacy',
            action: $supplier ? 'supplier.updated' : 'supplier.created',
            recordType: 'suppliers',
            recordId: $saved->id,
            newValues: ['supplier_code' => $saved->supplier_code, 'name' => $saved->name],
            request: $request,
        );

        return $saved;
    }

    /** @param array{supplier_id: string, expected_at?: ?string, notes?: ?string, items: list<array<string, mixed>>} $data */
    public function createPurchaseOrder(User $actor, array $data, ?Request $request = null): PurchaseOrder
    {
        $supplier = Supplier::query()
            ->where('clinic_id', $actor->clinic_id)
            ->findOrFail($data['supplier_id']);

        return DB::transaction(function () use ($actor, $supplier, $data, $request): PurchaseOrder {
            $prefix = 'PO-'.now()->format('Ymd').'-';
            $poNumber = $this->numberGenerator->next('purchase_orders', 'purchase_order_no', $actor->clinic_id, $prefix);

            $subtotal = 0.0;
            $preparedItems = [];

            foreach ($data['items'] as $row) {
                $medicine = Medicine::query()
                    ->where('clinic_id', $actor->clinic_id)
                    ->findOrFail($row['medicine_id']);

                $qty = (float) $row['quantity_ordered'];
                $unitCost = round((float) $row['unit_cost'], 0);
                $lineTotal = round($qty * $unitCost, 0);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'medicine_id' => $medicine->id,
                    'unit_id' => $medicine->base_unit_id,
                    'quantity_ordered' => $qty,
                    'unit_cost' => $unitCost,
                    'quantity_received' => 0,
                    'line_total' => $lineTotal,
                ];
            }

            $po = PurchaseOrder::query()->create([
                'clinic_id' => $actor->clinic_id,
                'purchase_order_no' => $poNumber,
                'supplier_id' => $supplier->id,
                'status' => 'submitted',
                'ordered_at' => now(),
                'expected_at' => ! empty($data['expected_at']) ? $data['expected_at'] : null,
                'subtotal' => $subtotal,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);

            foreach ($preparedItems as $item) {
                PurchaseOrderItem::query()->create(['purchase_order_id' => $po->id, ...$item]);
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'procurement.po_created',
                recordType: 'purchase_orders',
                recordId: $po->id,
                newValues: ['purchase_order_no' => $poNumber, 'supplier' => $supplier->name, 'subtotal' => $subtotal],
                request: $request,
            );

            return $po->load('items');
        });
    }

    /** @param array{supplier_id: string, purchase_order_id?: ?string, notes?: ?string, items: list<array<string, mixed>>} $data */
    public function receiveGoods(User $actor, array $data, ?Request $request = null): GoodsReceipt
    {
        $supplier = Supplier::query()
            ->where('clinic_id', $actor->clinic_id)
            ->findOrFail($data['supplier_id']);

        return DB::transaction(function () use ($actor, $supplier, $data, $request): GoodsReceipt {
            $po = null;
            if (! empty($data['purchase_order_id'])) {
                $po = PurchaseOrder::query()
                    ->where('clinic_id', $actor->clinic_id)
                    ->lockForUpdate()
                    ->findOrFail($data['purchase_order_id']);

                if ($po->status === 'cancelled') {
                    throw ValidationException::withMessages(['purchase_order_id' => 'PO yang dibatalkan tidak dapat diterima.']);
                }
            }

            $prefix = 'GR-'.now()->format('Ymd').'-';
            $receiptNumber = $this->numberGenerator->next('goods_receipts', 'receipt_number', $actor->clinic_id, $prefix);

            $receipt = GoodsReceipt::query()->create([
                'clinic_id' => $actor->clinic_id,
                'receipt_number' => $receiptNumber,
                'purchase_order_id' => $po?->id,
                'supplier_id' => $supplier->id,
                'received_at' => now(),
                'status' => 'received',
                'notes' => $data['notes'] ?? null,
                'received_by' => $actor->id,
            ]);

            foreach ($data['items'] as $row) {
                $qty = (float) $row['quantity_received'];
                $unitCost = round((float) $row['unit_cost'], 0);
                $medicine = Medicine::query()
                    ->where('clinic_id', $actor->clinic_id)
                    ->findOrFail($row['medicine_id']);

                $poItem = null;
                if (! empty($row['purchase_order_item_id'])) {
                    $poItem = PurchaseOrderItem::query()->lockForUpdate()->findOrFail($row['purchase_order_item_id']);
                    if ($po && $poItem->purchase_order_id !== $po->id) {
                        throw ValidationException::withMessages(['items' => 'Item PO tidak sesuai dengan PO yang dipilih.']);
                    }
                    $remaining = round($poItem->quantity_ordered - $poItem->quantity_received, 3);
                    if ($qty > $remaining) {
                        throw ValidationException::withMessages([
                            'items' => "Jumlah terima melebihi sisa pesanan PO ({$remaining}).",
                        ]);
                    }
                }

                $batchNumber = strtoupper(trim((string) $row['batch_number']));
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
                        'unit_cost' => $unitCost,
                        'supplier_id' => $supplier->id,
                        'expiry_date' => ! empty($row['expiry_date']) ? $row['expiry_date'] : $batch->expiry_date,
                        'status' => $batch->status === 'depleted' ? 'available' : $batch->status,
                    ])->save();
                } else {
                    $after = $qty;
                    $batch = MedicineBatch::query()->create([
                        'clinic_id' => $actor->clinic_id,
                        'medicine_id' => $medicine->id,
                        'batch_number' => $batchNumber,
                        'expiry_date' => ! empty($row['expiry_date']) ? $row['expiry_date'] : null,
                        'received_date' => now()->toDateString(),
                        'supplier_id' => $supplier->id,
                        'unit_cost' => $unitCost,
                        'on_hand_quantity' => $after,
                        'reserved_quantity' => 0,
                        'status' => 'available',
                    ]);
                }

                GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $poItem?->id,
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $batch->id,
                    'unit_id' => $medicine->base_unit_id,
                    'quantity_received' => $qty,
                    'unit_cost' => $unitCost,
                ]);

                StockMovement::query()->create([
                    'clinic_id' => $actor->clinic_id,
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $batch->id,
                    'movement_type' => 'purchase_receipt',
                    'quantity_delta' => $qty,
                    'quantity_after' => $after,
                    'source_type' => 'goods_receipts',
                    'source_id' => $receipt->id,
                    'reason' => "Penerimaan barang {$receiptNumber} dari {$supplier->name}",
                    'performed_by' => $actor->id,
                    'occurred_at' => now(),
                ]);

                if ($poItem) {
                    $poItem->forceFill([
                        'quantity_received' => round($poItem->quantity_received + $qty, 3),
                    ])->save();
                }
            }

            if ($po) {
                $poItems = PurchaseOrderItem::query()->where('purchase_order_id', $po->id)->get();
                $allReceived = $poItems->every(fn (PurchaseOrderItem $i): bool => $i->quantity_received >= $i->quantity_ordered);
                $po->forceFill(['status' => $allReceived ? 'received' : 'partially_received'])->save();
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'pharmacy',
                action: 'procurement.goods_received',
                recordType: 'goods_receipts',
                recordId: $receipt->id,
                newValues: ['receipt_number' => $receiptNumber, 'supplier' => $supplier->name, 'po_number' => $po?->purchase_order_no],
                request: $request,
            );

            return $receipt->load('items');
        });
    }
}
