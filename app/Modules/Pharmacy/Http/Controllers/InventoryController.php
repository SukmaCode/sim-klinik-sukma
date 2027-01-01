<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Http\Requests\AdjustStockRequest;
use App\Modules\Pharmacy\Http\Requests\ReceiveBatchRequest;
use App\Modules\Pharmacy\Http\Requests\StoreMedicineRequest;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Pharmacy\Models\Unit;
use App\Modules\Pharmacy\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $today = now()->startOfDay();

        $units = Unit::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('unit_name')
            ->get(['id', 'unit_code', 'unit_name']);

        $stockSums = DB::table('medicine_batches')
            ->where('clinic_id', $clinicId)
            ->where('status', 'available')
            ->where(function ($query) use ($today): void {
                $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today->toDateString());
            })
            ->selectRaw('medicine_id, SUM(on_hand_quantity - reserved_quantity) as total_available')
            ->groupBy('medicine_id')
            ->pluck('total_available', 'medicine_id');

        $medicines = Medicine::query()
            ->where('clinic_id', $clinicId)
            ->with('baseUnit:id,unit_code,unit_name')
            ->orderBy('name')
            ->get()
            ->map(fn (Medicine $med): array => [
                'id' => $med->id,
                'medicine_code' => $med->medicine_code,
                'name' => $med->name,
                'generic_name' => $med->generic_name,
                'dosage_form' => $med->dosage_form,
                'strength' => $med->strength,
                'base_unit_id' => $med->base_unit_id,
                'unit_name' => $med->baseUnit?->unit_name ?? 'Unit',
                'minimum_stock' => (float) $med->minimum_stock,
                'default_selling_price' => (float) $med->default_selling_price,
                'is_prescription' => $med->is_prescription,
                'is_active' => $med->is_active,
                'available_stock' => max(0, (float) ($stockSums->get($med->id, 0))),
            ])
            ->values();

        $batches = MedicineBatch::query()
            ->where('clinic_id', $clinicId)
            ->with('medicine:id,name,medicine_code')
            ->orderByRaw('expiry_date IS NULL ASC, expiry_date ASC, received_date ASC')
            ->get()
            ->map(function (MedicineBatch $batch) use ($today): array {
                $days = $batch->expiry_date ? (int) $today->diffInDays($batch->expiry_date->startOfDay(), false) : null;

                return [
                    'id' => $batch->id,
                    'medicine_id' => $batch->medicine_id,
                    'medicine_name' => $batch->medicine?->name ?? 'Obat',
                    'batch_number' => $batch->batch_number,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'received_date' => $batch->received_date->toDateString(),
                    'unit_cost' => (float) $batch->unit_cost,
                    'on_hand_quantity' => (float) $batch->on_hand_quantity,
                    'reserved_quantity' => (float) $batch->reserved_quantity,
                    'available_quantity' => round($batch->on_hand_quantity - $batch->reserved_quantity, 3),
                    'days_to_expiry' => $days,
                    'expiring_soon' => $days !== null && $days <= 90,
                    'is_expired' => $days !== null && $days < 0,
                    'status' => $batch->status,
                ];
            })
            ->values();

        $movements = StockMovement::query()
            ->where('clinic_id', $clinicId)
            ->with(['medicine:id,name', 'batch:id,batch_number', 'actor:id,name'])
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get()
            ->map(fn (StockMovement $mv): array => [
                'id' => $mv->id,
                'medicine_name' => $mv->medicine?->name ?? 'Obat',
                'batch_number' => $mv->batch?->batch_number ?? '-',
                'movement_type' => $mv->movement_type,
                'quantity_delta' => (float) $mv->quantity_delta,
                'quantity_after' => $mv->quantity_after !== null ? (float) $mv->quantity_after : null,
                'reason' => $mv->reason,
                'actor_name' => $mv->actor?->name ?? 'Sistem',
                'occurred_at' => $mv->occurred_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Pharmacy::InventoryIndex', [
            'units' => $units,
            'medicines' => $medicines,
            'batches' => $batches,
            'movements' => $movements,
            'permissions' => [
                'canReceive' => $request->user()->hasPermission('inventory.receive'),
                'canAdjust' => $request->user()->hasPermission('inventory.adjust'),
            ],
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        if (! $request->user()->hasPermission('inventory.receive')) {
            abort(403, 'Anda tidak memiliki hak akses menambah satuan obat.');
        }

        $validated = $request->validate([
            'unit_code' => ['required', 'string', 'max:30'],
            'unit_name' => ['required', 'string', 'max:80'],
        ]);

        $this->inventoryService->createUnit($request->user(), $validated);

        return redirect()->route('pharmacy.inventory.index')
            ->with('success', 'Satuan obat berhasil disimpan.');
    }

    public function storeMedicine(StoreMedicineRequest $request): RedirectResponse
    {
        $medicine = $this->inventoryService->createMedicine($request->user(), $request->validated(), $request);

        return redirect()->route('pharmacy.inventory.index')
            ->with('success', "Master obat {$medicine->name} berhasil ditambahkan.");
    }

    public function updateMedicine(StoreMedicineRequest $request, Medicine $medicine): RedirectResponse
    {
        $this->inventoryService->updateMedicine($request->user(), $medicine, $request->validated(), $request);

        return redirect()->route('pharmacy.inventory.index')
            ->with('success', "Data obat {$medicine->name} berhasil diperbarui.");
    }

    public function receiveBatch(ReceiveBatchRequest $request): RedirectResponse
    {
        $batch = $this->inventoryService->receiveBatch($request->user(), $request->validated(), $request);

        return redirect()->route('pharmacy.inventory.index')
            ->with('success', "Batch {$batch->batch_number} berhasil diterima dan dicatat ke mutasi stok.");
    }

    public function adjustStock(AdjustStockRequest $request, MedicineBatch $batch): RedirectResponse
    {
        $this->inventoryService->adjustBatchStock($request->user(), $batch, $request->validated(), $request);

        return redirect()->route('pharmacy.inventory.index')
            ->with('success', "Penyesuaian stok batch {$batch->batch_number} berhasil dicatat.");
    }
}
