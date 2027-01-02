<?php

namespace App\Modules\Reporting\Contracts;

use App\Models\User;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use Illuminate\Support\Facades\DB;

class RoleDashboardQuery
{
    public function __construct(
        private readonly ClinicCatalogQuery $catalogQuery,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $clinicId = $user->clinic_id;
        $today = now();
        $todayDate = $today->toDateString();
        $monthStart = $today->copy()->startOfMonth();
        $soonDate = $today->copy()->addDays(90)->toDateString();

        $blocks = [];

        if ($user->hasPermission('visits.view')) {
            $counts = DB::table('visits')
                ->where('clinic_id', $clinicId)
                ->whereDate('registered_at', $todayDate)
                ->selectRaw("
                    SUM(CASE WHEN status IN ('registered', 'waiting') THEN 1 ELSE 0 END) as waiting,
                    SUM(CASE WHEN status IN ('in_service', 'follow_up_required', 'ready_to_close') THEN 1 ELSE 0 END) as in_service,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    COUNT(*) as total
                ")
                ->first();

            $blocks['visits'] = [
                'waiting' => (int) ($counts->waiting ?? 0),
                'in_service' => (int) ($counts->in_service ?? 0),
                'completed' => (int) ($counts->completed ?? 0),
                'total' => (int) ($counts->total ?? 0),
            ];
        }

        if ($user->hasPermission('medical_records.view')) {
            $activeVisitsToday = DB::table('visits')
                ->where('clinic_id', $clinicId)
                ->whereDate('registered_at', $todayDate)
                ->whereNotIn('status', ['cancelled', 'no_show', 'draft'])
                ->pluck('id');

            $signedVisitCount = $activeVisitsToday->isNotEmpty()
                ? DB::table('medical_records')
                    ->where('clinic_id', $clinicId)
                    ->whereIn('visit_id', $activeVisitsToday->all())
                    ->where('record_type', 'doctor_note')
                    ->where('status', 'signed')
                    ->distinct('visit_id')
                    ->count('visit_id')
                : 0;

            $blocks['clinical'] = [
                'awaiting_doctor_note' => max(0, $activeVisitsToday->count() - $signedVisitCount),
                'signed_today' => $signedVisitCount,
                'schedules_today' => $this->catalogQuery->schedulesForDate($clinicId, $today),
            ];
        }

        if ($user->hasPermission('prescriptions.dispense') || $user->hasPermission('inventory.view')) {
            $activeRx = DB::table('prescriptions')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
                ->count();

            $stockByMedicine = DB::table('medicine_batches')
                ->where('clinic_id', $clinicId)
                ->where('status', 'available')
                ->where(function ($query) use ($todayDate): void {
                    $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $todayDate);
                })
                ->selectRaw('medicine_id, SUM(on_hand_quantity - reserved_quantity) as avail')
                ->groupBy('medicine_id')
                ->pluck('avail', 'medicine_id');

            $lowStockCount = DB::table('medicines')
                ->where('clinic_id', $clinicId)
                ->where('is_active', true)
                ->get(['id', 'minimum_stock'])
                ->filter(fn ($med): bool => ((float) ($stockByMedicine->get($med->id, 0))) <= (float) $med->minimum_stock)
                ->count();

            $expiringSoonCount = DB::table('medicine_batches')
                ->where('clinic_id', $clinicId)
                ->where('status', 'available')
                ->where('on_hand_quantity', '>', 0)
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '<=', $soonDate)
                ->count();

            $blocks['pharmacy'] = [
                'active_prescriptions' => $activeRx,
                'low_stock_count' => $lowStockCount,
                'expiring_soon_count' => $expiringSoonCount,
            ];
        }

        if ($user->hasPermission('lab_orders.view') || $user->hasPermission('lab_results.enter')) {
            $pendingLab = DB::table('lab_orders')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['ordered', 'sample_collected', 'needs_recollection'])
                ->count();

            $awaitingValidation = DB::table('lab_results')
                ->join('lab_order_items', 'lab_order_items.id', '=', 'lab_results.lab_order_item_id')
                ->join('lab_orders', 'lab_orders.id', '=', 'lab_order_items.lab_order_id')
                ->where('lab_orders.clinic_id', $clinicId)
                ->where('lab_results.status', 'draft')
                ->count();

            $blocks['laboratory'] = [
                'pending_orders' => $pendingLab,
                'awaiting_validation' => $awaitingValidation,
            ];
        }

        if ($user->hasPermission('invoices.view')) {
            $unpaid = DB::table('invoices')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['open', 'partially_paid', 'overdue'])
                ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(balance_due), 0) as total_due')
                ->first();

            $hasOpenShift = $user->hasPermission('payments.create')
                ? DB::table('cashier_shifts')
                    ->where('clinic_id', $clinicId)
                    ->where('cashier_user_id', $user->id)
                    ->where('status', 'open')
                    ->exists()
                : null;

            $blocks['billing'] = [
                'unpaid_count' => (int) ($unpaid->total_count ?? 0),
                'balance_due' => (float) ($unpaid->total_due ?? 0),
                'has_open_shift' => $hasOpenShift,
            ];
        }

        if ($user->hasPermission('reports.financial.view')) {
            $todayGross = (float) DB::table('payments')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
                ->whereDate('paid_at', $todayDate)
                ->sum('amount');

            $todayRefund = (float) DB::table('refunds')
                ->where('clinic_id', $clinicId)
                ->where('status', 'succeeded')
                ->whereDate('processed_at', $todayDate)
                ->sum('amount');

            $monthGross = (float) DB::table('payments')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
                ->where('paid_at', '>=', $monthStart->startOfDay())
                ->sum('amount');

            $monthRefund = (float) DB::table('refunds')
                ->where('clinic_id', $clinicId)
                ->where('status', 'succeeded')
                ->where('processed_at', '>=', $monthStart->startOfDay())
                ->sum('amount');

            $blocks['financial'] = [
                'today_net' => $todayGross - $todayRefund,
                'month_net' => $monthGross - $monthRefund,
            ];
        }

        return $blocks;
    }
}
