<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Models\GoodsReceipt;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\PurchaseOrder;
use App\Modules\Pharmacy\Models\Supplier;
use App\Modules\Pharmacy\Services\ProcurementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProcurementController extends Controller
{
    public function __construct(
        private readonly ProcurementService $procurementService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $clinicId = $user->clinic_id;

        $suppliers = Supplier::query()->where('clinic_id', $clinicId)->orderBy('name')->get();
        $medicines = Medicine::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->with('baseUnit:id,unit_name')
            ->orderBy('name')
            ->get()
            ->map(fn (Medicine $m): array => [
                'id' => $m->id,
                'medicine_code' => $m->medicine_code,
                'name' => $m->name,
                'unit_name' => $m->baseUnit?->unit_name ?? 'Unit',
            ])
            ->values();

        $purchaseOrders = PurchaseOrder::query()
            ->where('clinic_id', $clinicId)
            ->with(['supplier:id,name', 'items.medicine:id,name'])
            ->orderByDesc('ordered_at')
            ->limit(50)
            ->get()
            ->map(fn (PurchaseOrder $po): array => [
                'id' => $po->id,
                'purchase_order_no' => $po->purchase_order_no,
                'supplier_id' => $po->supplier_id,
                'supplier_name' => $po->supplier?->name ?? '-',
                'status' => $po->status,
                'subtotal' => (float) $po->subtotal,
                'ordered_at' => $po->ordered_at?->toIso8601String(),
                'items' => $po->items->map(fn ($i): array => [
                    'id' => $i->id,
                    'medicine_id' => $i->medicine_id,
                    'medicine_name' => $i->medicine?->name ?? '-',
                    'quantity_ordered' => (float) $i->quantity_ordered,
                    'quantity_received' => (float) $i->quantity_received,
                    'unit_cost' => (float) $i->unit_cost,
                ])->values()->all(),
            ])
            ->values();

        $goodsReceipts = GoodsReceipt::query()
            ->where('clinic_id', $clinicId)
            ->with(['supplier:id,name', 'purchaseOrder:id,purchase_order_no', 'items.medicine:id,name', 'items.batch:id,batch_number'])
            ->orderByDesc('received_at')
            ->limit(50)
            ->get()
            ->map(fn (GoodsReceipt $gr): array => [
                'id' => $gr->id,
                'receipt_number' => $gr->receipt_number,
                'supplier_name' => $gr->supplier?->name ?? '-',
                'po_number' => $gr->purchaseOrder?->purchase_order_no,
                'received_at' => $gr->received_at?->toIso8601String(),
                'items' => $gr->items->map(fn ($i): array => [
                    'medicine_name' => $i->medicine?->name ?? '-',
                    'batch_number' => $i->batch?->batch_number ?? '-',
                    'quantity_received' => (float) $i->quantity_received,
                    'unit_cost' => (float) $i->unit_cost,
                ])->values()->all(),
            ])
            ->values();

        return Inertia::render('Pharmacy::ProcurementIndex', [
            'suppliers' => $suppliers,
            'medicines' => $medicines,
            'purchaseOrders' => $purchaseOrders,
            'goodsReceipts' => $goodsReceipts,
            'canReceive' => $user->hasPermission('inventory.receive'),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:180'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $supplier = $this->procurementService->saveSupplier($request->user(), $validated, null, $request);

        return redirect()->route('pharmacy.procurement.index')
            ->with('success', "Supplier {$supplier->name} berhasil ditambahkan.");
    }

    public function storePurchaseOrder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'expected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'uuid'],
            'items.*.quantity_ordered' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $po = $this->procurementService->createPurchaseOrder($request->user(), $validated, $request);

        return redirect()->route('pharmacy.procurement.index')
            ->with('success', "Purchase Order {$po->purchase_order_no} berhasil dibuat.");
    }

    public function storeGoodsReceipt(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'purchase_order_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'uuid'],
            'items.*.purchase_order_item_id' => ['nullable', 'uuid'],
            'items.*.batch_number' => ['required', 'string', 'max:100'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity_received' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $receipt = $this->procurementService->receiveGoods($request->user(), $validated, $request);

        return redirect()->route('pharmacy.procurement.index')
            ->with('success', "Penerimaan barang {$receipt->receipt_number} berhasil dicatat dan stok batch diperbarui.");
    }
}
