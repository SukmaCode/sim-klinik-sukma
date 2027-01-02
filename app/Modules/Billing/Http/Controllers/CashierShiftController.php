<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Services\CashierShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierShiftController extends Controller
{
    public function __construct(
        private readonly CashierShiftService $shiftService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $openShift = $this->shiftService->findOpenShift($user->clinic_id, $user->id);

        $activeSummary = null;
        if ($openShift) {
            $openShift->load('transactions.recorder:id,name');
            $activeSummary = [
                'id' => $openShift->id,
                'shift_number' => $openShift->shift_number,
                'status' => $openShift->status,
                'opened_at' => $openShift->opened_at?->toIso8601String(),
                ...$this->shiftService->expectedCashForShift($openShift),
                'transactions' => $openShift->transactions->map(fn ($tx): array => [
                    'id' => $tx->id,
                    'transaction_type' => $tx->transaction_type,
                    'amount' => (float) $tx->amount,
                    'reason' => $tx->reason,
                    'recorder_name' => $tx->recorder?->name ?? 'Kasir',
                    'created_at' => $tx->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        }

        $shifts = CashierShift::query()
            ->where('clinic_id', $user->clinic_id)
            ->with(['cashier:id,name', 'reviewer:id,name'])
            ->orderByDesc('opened_at')
            ->limit(50)
            ->get()
            ->map(fn (CashierShift $shift): array => [
                'id' => $shift->id,
                'shift_number' => $shift->shift_number,
                'cashier_name' => $shift->cashier?->name ?? 'Kasir',
                'reviewer_name' => $shift->reviewer?->name,
                'status' => $shift->status,
                'opened_at' => $shift->opened_at?->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'opening_cash' => (float) $shift->opening_cash,
                'expected_cash' => $shift->expected_cash,
                'actual_cash' => $shift->actual_cash,
                'cash_difference' => $shift->cash_difference,
                'closing_notes' => $shift->closing_notes,
            ])
            ->values();

        return Inertia::render('Billing::CashierShiftsIndex', [
            'activeShift' => $activeSummary,
            'shifts' => $shifts,
            'permissions' => [
                'canOperate' => $user->hasPermission('payments.create'),
                'canReview' => $user->hasPermission('reports.financial.view') || $user->hasPermission('payments.void'),
            ],
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
        ]);

        $shift = $this->shiftService->openShift($request->user(), (float) $validated['opening_cash'], $request);

        return redirect()->route('billing.shifts.index')
            ->with('success', "Sesi kasir {$shift->shift_number} berhasil dibuka.");
    }

    public function storeTransaction(Request $request, CashierShift $cashierShift): RedirectResponse
    {
        $validated = $request->validate([
            'transaction_type' => ['required', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->shiftService->recordCashTransaction(
            $request->user(),
            $cashierShift,
            (string) $validated['transaction_type'],
            (float) $validated['amount'],
            (string) $validated['reason'],
            $request,
        );

        return redirect()->route('billing.shifts.index')
            ->with('success', 'Mutasi kas sesi berhasil dicatat.');
    }

    public function close(Request $request, CashierShift $cashierShift): RedirectResponse
    {
        $validated = $request->validate([
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $shift = $this->shiftService->closeShift(
            $request->user(),
            $cashierShift,
            (float) $validated['actual_cash'],
            $validated['closing_notes'] ?? null,
            $request,
        );

        return redirect()->route('billing.shifts.index')
            ->with('success', "Sesi kasir {$shift->shift_number} telah ditutup dan direkonsiliasi.");
    }

    public function review(Request $request, CashierShift $cashierShift): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $this->shiftService->reviewShift($request->user(), $cashierShift, $validated['notes'] ?? null, $request);

        return redirect()->route('billing.shifts.index')
            ->with('success', "Sesi kasir {$shift->shift_number} ditandai telah ditinjau.");
    }
}
