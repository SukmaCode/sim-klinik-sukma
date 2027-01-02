<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Models\StockOpname;
use App\Modules\Pharmacy\Services\StockOpnameService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    public function __construct(
        private readonly StockOpnameService $opnameService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $opnames = StockOpname::query()
            ->where('clinic_id', $user->clinic_id)
            ->with(['counter:id,name', 'approver:id,name', 'items.medicine:id,name', 'items.batch:id,batch_number,expiry_date'])
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (StockOpname $so): array => [
                'id' => $so->id,
                'opname_number' => $so->opname_number,
                'status' => $so->status,
                'notes' => $so->notes,
                'counter_name' => $so->counter?->name ?? '-',
                'approver_name' => $so->approver?->name,
                'counted_at' => $so->counted_at?->toIso8601String(),
                'approved_at' => $so->approved_at?->toIso8601String(),
                'items' => $so->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'medicine_name' => $item->medicine?->name ?? '-',
                    'batch_number' => $item->batch?->batch_number ?? '-',
                    'system_quantity' => (float) $item->system_quantity,
                    'counted_quantity' => (float) $item->counted_quantity,
                    'variance_quantity' => (float) ($item->variance_quantity ?? ($item->counted_quantity - $item->system_quantity)),
                    'notes' => $item->notes,
                ])->values()->all(),
            ])
            ->values();

        return Inertia::render('Pharmacy::StockOpnameIndex', [
            'opnames' => $opnames,
            'canOpname' => $user->hasPermission('inventory.stock_opname'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $opname = $this->opnameService->createOpname($request->user(), $validated['notes'] ?? null, $request);

        return redirect()->route('pharmacy.opnames.index')
            ->with('success', "Stok opname {$opname->opname_number} berhasil dibuat dari saldo batch aktif.");
    }

    public function submitCounts(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'uuid'],
            'items.*.counted_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $this->opnameService->submitCounts($request->user(), $stockOpname, $validated['items'], $request);

        return redirect()->route('pharmacy.opnames.index')
            ->with('success', "Hasil hitung fisik {$stockOpname->opname_number} disimpan dan menunggu persetujuan.");
    }

    public function approve(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        $this->opnameService->approveOpname($request->user(), $stockOpname, $request);

        return redirect()->route('pharmacy.opnames.index')
            ->with('success', "Stok opname {$stockOpname->opname_number} disetujui dan selisih stok telah dicatat ke ledger.");
    }
}
