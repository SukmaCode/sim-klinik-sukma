<?php

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array<string, mixed> */
    public function financialSummary(string $clinicId, CarbonInterface $from, CarbonInterface $to, ?string $methodCode = null): array
    {
        $fromAt = $from->copy()->startOfDay();
        $toAt = $to->copy()->endOfDay();

        $paymentsQuery = DB::table('payments')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('patients', 'patients.id', '=', 'invoices.patient_id')
            ->where('payments.clinic_id', $clinicId)
            ->whereIn('payments.status', ['paid', 'partially_refunded', 'refunded'])
            ->whereBetween('payments.paid_at', [$fromAt, $toAt])
            ->when($methodCode !== null && $methodCode !== '' && $methodCode !== 'all', fn ($q) => $q->where('payment_methods.code', $methodCode));

        $grossPayments = (float) (clone $paymentsQuery)->sum('payments.amount');

        $refundsQuery = DB::table('refunds')
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('refunds.clinic_id', $clinicId)
            ->where('refunds.status', 'succeeded')
            ->whereBetween('refunds.processed_at', [$fromAt, $toAt])
            ->when($methodCode !== null && $methodCode !== '' && $methodCode !== 'all', fn ($q) => $q->where('payment_methods.code', $methodCode));

        $totalRefunds = (float) (clone $refundsQuery)->sum('refunds.amount');

        $byMethod = DB::table('payments')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('payments.clinic_id', $clinicId)
            ->whereIn('payments.status', ['paid', 'partially_refunded', 'refunded'])
            ->whereBetween('payments.paid_at', [$fromAt, $toAt])
            ->when($methodCode !== null && $methodCode !== '' && $methodCode !== 'all', fn ($q) => $q->where('payment_methods.code', $methodCode))
            ->groupBy('payment_methods.code', 'payment_methods.name')
            ->get([
                'payment_methods.code',
                'payment_methods.name',
                DB::raw('COUNT(*) as tx_count'),
                DB::raw('COALESCE(SUM(payments.amount), 0) as total_amount'),
            ])
            ->map(fn ($row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'tx_count' => (int) $row->tx_count,
                'total_amount' => (float) $row->total_amount,
            ])
            ->values()
            ->all();

        $byCategory = DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.clinic_id', $clinicId)
            ->whereNotIn('invoices.status', ['void', 'cancelled'])
            ->whereBetween('invoices.issued_at', [$fromAt, $toAt])
            ->groupBy('invoice_items.item_type')
            ->get([
                'invoice_items.item_type',
                DB::raw('COUNT(*) as item_count'),
                DB::raw('COALESCE(SUM(invoice_items.line_total), 0) as total_amount'),
            ])
            ->map(fn ($row): array => [
                'item_type' => $row->item_type,
                'item_count' => (int) $row->item_count,
                'total_amount' => (float) $row->total_amount,
            ])
            ->values()
            ->all();

        $openReceivables = DB::table('invoices')
            ->where('clinic_id', $clinicId)
            ->whereIn('status', ['open', 'partially_paid', 'overdue'])
            ->selectRaw('COUNT(*) as invoice_count, COALESCE(SUM(balance_due), 0) as total_due')
            ->first();

        $recentPayments = (clone $paymentsQuery)
            ->orderByDesc('payments.paid_at')
            ->limit(100)
            ->get([
                'payments.payment_number',
                'payments.amount',
                'payments.status',
                'payments.paid_at',
                'payment_methods.name as method_name',
                'payment_methods.code as method_code',
                'invoices.invoice_number',
                'patients.patient_number',
                'patients.full_name as patient_name',
            ])
            ->map(fn ($row): array => [
                'payment_number' => $row->payment_number,
                'invoice_number' => $row->invoice_number,
                'patient_number' => $row->patient_number,
                'patient_name' => $row->patient_name,
                'method_name' => $row->method_name,
                'method_code' => $row->method_code,
                'amount' => (float) $row->amount,
                'status' => $row->status,
                'paid_at' => $row->paid_at,
            ])
            ->values()
            ->all();

        return [
            'gross_payments' => $grossPayments,
            'total_refunds' => $totalRefunds,
            'net_revenue' => $grossPayments - $totalRefunds,
            'open_receivables_count' => (int) ($openReceivables->invoice_count ?? 0),
            'open_receivables_amount' => (float) ($openReceivables->total_due ?? 0),
            'by_method' => $byMethod,
            'by_category' => $byCategory,
            'recent_payments' => $recentPayments,
        ];
    }

    /** @return array<string, mixed> */
    public function operationalSummary(string $clinicId, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromAt = $from->copy()->startOfDay();
        $toAt = $to->copy()->endOfDay();
        $todayDate = now()->toDateString();
        $soonDate = now()->addDays(90)->toDateString();

        $visitsByStatus = DB::table('visits')
            ->where('clinic_id', $clinicId)
            ->whereBetween('registered_at', [$fromAt, $toAt])
            ->groupBy('status')
            ->get(['status', DB::raw('COUNT(*) as total')])
            ->map(fn ($row): array => [
                'status' => $row->status,
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $visitsByQueueType = DB::table('queue_entries')
            ->join('queue_types', 'queue_types.id', '=', 'queue_entries.queue_type_id')
            ->where('queue_entries.clinic_id', $clinicId)
            ->whereBetween('queue_entries.queue_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('queue_types.code', 'queue_types.name')
            ->get(['queue_types.code', 'queue_types.name', DB::raw('COUNT(*) as total')])
            ->map(fn ($row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $labValidatedCount = DB::table('lab_orders')
            ->where('clinic_id', $clinicId)
            ->where('status', 'validated')
            ->whereBetween('completed_at', [$fromAt, $toAt])
            ->count();

        $rxDispensedCount = DB::table('dispensings')
            ->where('clinic_id', $clinicId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('dispensed_at', [$fromAt, $toAt])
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

        $lowStockMedicines = DB::table('medicines')
            ->join('units', 'units.id', '=', 'medicines.base_unit_id')
            ->where('medicines.clinic_id', $clinicId)
            ->where('medicines.is_active', true)
            ->orderBy('medicines.name')
            ->get(['medicines.id', 'medicines.medicine_code', 'medicines.name', 'medicines.minimum_stock', 'units.unit_name'])
            ->map(function ($med) use ($stockByMedicine): array {
                $avail = max(0, (float) ($stockByMedicine->get($med->id, 0)));

                return [
                    'medicine_code' => $med->medicine_code,
                    'name' => $med->name,
                    'available_stock' => $avail,
                    'minimum_stock' => (float) $med->minimum_stock,
                    'unit_name' => $med->unit_name,
                ];
            })
            ->filter(fn (array $row): bool => $row['available_stock'] <= $row['minimum_stock'])
            ->values()
            ->all();

        $expiringBatches = DB::table('medicine_batches')
            ->join('medicines', 'medicines.id', '=', 'medicine_batches.medicine_id')
            ->where('medicine_batches.clinic_id', $clinicId)
            ->where('medicine_batches.status', 'available')
            ->where('medicine_batches.on_hand_quantity', '>', 0)
            ->whereNotNull('medicine_batches.expiry_date')
            ->where('medicine_batches.expiry_date', '<=', $soonDate)
            ->orderBy('medicine_batches.expiry_date')
            ->get([
                'medicines.name as medicine_name',
                'medicine_batches.batch_number',
                'medicine_batches.expiry_date',
                'medicine_batches.on_hand_quantity',
            ])
            ->map(fn ($row): array => [
                'medicine_name' => $row->medicine_name,
                'batch_number' => $row->batch_number,
                'expiry_date' => $row->expiry_date,
                'on_hand_quantity' => (float) $row->on_hand_quantity,
            ])
            ->values()
            ->all();

        return [
            'visits_by_status' => $visitsByStatus,
            'visits_by_queue_type' => $visitsByQueueType,
            'lab_validated_count' => $labValidatedCount,
            'rx_dispensed_count' => $rxDispensedCount,
            'low_stock_medicines' => $lowStockMedicines,
            'expiring_batches' => $expiringBatches,
        ];
    }

    public function streamFinancialCsv(
        User $actor,
        CarbonInterface $from,
        CarbonInterface $to,
        ?string $methodCode = null,
        ?Request $request = null,
    ): StreamedResponse {
        $summary = $this->financialSummary($actor->clinic_id, $from, $to, $methodCode);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'reporting',
            action: 'reporting.exported',
            recordType: 'payments',
            newValues: [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'method' => $methodCode ?? 'all',
                'row_count' => count($summary['recent_payments']),
            ],
            request: $request,
        );

        $filename = sprintf('laporan-keuangan-%s-sd-%s.csv', $from->format('Ymd'), $to->format('Ymd'));

        return response()->streamDownload(function () use ($summary): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM agar Excel membuka karakter Indonesia dengan benar
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['No. Pembayaran', 'No. Invoice', 'No. RM', 'Nama Pasien', 'Metode', 'Nominal (Rp)', 'Status', 'Waktu Bayar']);

            foreach ($summary['recent_payments'] as $row) {
                fputcsv($out, [
                    $this->sanitizeCsvCell((string) $row['payment_number']),
                    $this->sanitizeCsvCell((string) $row['invoice_number']),
                    $this->sanitizeCsvCell((string) $row['patient_number']),
                    $this->sanitizeCsvCell((string) $row['patient_name']),
                    $this->sanitizeCsvCell((string) $row['method_name']),
                    (string) $row['amount'],
                    $this->sanitizeCsvCell((string) $row['status']),
                    $this->sanitizeCsvCell((string) ($row['paid_at'] ?? '')),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
