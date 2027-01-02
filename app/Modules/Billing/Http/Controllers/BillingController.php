<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Modules\Billing\Cloud\Services\MidtransQrisGateway;
use App\Modules\Billing\Http\Requests\ProcessRefundRequest;
use App\Modules\Billing\Http\Requests\RecordPaymentRequest;
use App\Modules\Billing\Http\Requests\StoreInvoiceRequest;
use App\Modules\Billing\Http\Requests\VoidInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentIntent;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Services\CashierShiftService;
use App\Modules\Billing\Services\CloudPaymentSyncService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Billing\Services\QrisPaymentService;
use App\Modules\Laboratory\Contracts\LaboratoryBillingQuery;
use App\Modules\Patient\Contracts\PatientSummaryQuery;
use App\Modules\Pharmacy\Contracts\PharmacyBillingQuery;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly PaymentService $paymentService,
        private readonly CashierShiftService $shiftService,
        private readonly QrisPaymentService $qrisPaymentService,
        private readonly CloudPaymentSyncService $cloudSyncService,
        private readonly MidtransQrisGateway $midtransGateway,
        private readonly VisitGateway $visitGateway,
        private readonly PharmacyBillingQuery $pharmacyBillingQuery,
        private readonly LaboratoryBillingQuery $laboratoryBillingQuery,
        private readonly PatientSummaryQuery $patientQuery,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;

        $readyVisits = DB::table('visits')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.clinic_id', $clinicId)
            ->whereNotIn('visits.status', ['cancelled', 'no_show', 'draft'])
            ->orderByDesc('visits.registered_at')
            ->limit(50)
            ->get([
                'visits.id as visit_id',
                'visits.visit_number',
                'visits.status as visit_status',
                'visits.payment_guarantee',
                'visits.registered_at',
                'patients.patient_number',
                'patients.full_name as patient_name',
            ]);

        $visitIds = $readyVisits->pluck('visit_id')->all();
        $signedVisitIds = count($visitIds) > 0
            ? DB::table('medical_records')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->where('record_type', 'doctor_note')
                ->where('status', 'signed')
                ->pluck('visit_id')
                ->flip()
                ->all()
            : [];

        $pendingRxVisitIds = count($visitIds) > 0
            ? DB::table('prescriptions')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
                ->pluck('visit_id')
                ->flip()
                ->all()
            : [];

        $pendingLabVisitIds = count($visitIds) > 0
            ? DB::table('lab_orders')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection'])
                ->pluck('visit_id')
                ->flip()
                ->all()
            : [];

        $invoiceByVisit = count($visitIds) > 0
            ? DB::table('invoices')
                ->where('clinic_id', $clinicId)
                ->whereIn('visit_id', $visitIds)
                ->whereNotIn('status', ['void', 'cancelled'])
                ->orderByDesc('created_at')
                ->get(['id', 'visit_id', 'invoice_number', 'status', 'total_amount', 'balance_due'])
                ->groupBy('visit_id')
            : collect();

        $visitRows = $readyVisits->map(function ($row) use ($signedVisitIds, $pendingRxVisitIds, $pendingLabVisitIds, $invoiceByVisit): array {
            $activeInv = $invoiceByVisit->get($row->visit_id)?->first();
            $serviceCount = DB::table('visit_services')
                ->where('visit_id', $row->visit_id)
                ->where('status', '!=', 'cancelled')
                ->count();
            $dispensedCount = DB::table('dispensing_items')
                ->join('dispensings', 'dispensings.id', '=', 'dispensing_items.dispensing_id')
                ->join('prescriptions', 'prescriptions.id', '=', 'dispensings.prescription_id')
                ->where('prescriptions.visit_id', $row->visit_id)
                ->where('dispensings.status', '!=', 'cancelled')
                ->count();
            $labCount = DB::table('lab_order_items')
                ->join('lab_orders', 'lab_orders.id', '=', 'lab_order_items.lab_order_id')
                ->where('lab_orders.visit_id', $row->visit_id)
                ->whereNotIn('lab_orders.status', ['cancelled', 'rejected'])
                ->whereNotIn('lab_order_items.status', ['cancelled', 'rejected'])
                ->count();

            return [
                'visit_id' => $row->visit_id,
                'visit_number' => $row->visit_number,
                'visit_status' => $row->visit_status,
                'payment_guarantee' => $row->payment_guarantee,
                'registered_at' => $row->registered_at,
                'patient_number' => $row->patient_number,
                'patient_name' => $row->patient_name,
                'has_signed_doctor_note' => isset($signedVisitIds[$row->visit_id]),
                'has_pending_prescription' => isset($pendingRxVisitIds[$row->visit_id]),
                'has_pending_lab' => isset($pendingLabVisitIds[$row->visit_id]),
                'billable_count' => $serviceCount + $dispensedCount + $labCount,
                'latest_invoice' => $activeInv ? [
                    'id' => $activeInv->id,
                    'invoice_number' => $activeInv->invoice_number,
                    'status' => $activeInv->status,
                    'total_amount' => (float) $activeInv->total_amount,
                    'balance_due' => (float) $activeInv->balance_due,
                ] : null,
            ];
        })->values();

        $invoices = Invoice::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $patientIds = $invoices->pluck('patient_id')->unique()->all();
        $patientsMap = count($patientIds) > 0
            ? DB::table('patients')->whereIn('id', $patientIds)->get(['id', 'patient_number', 'full_name'])->keyBy('id')
            : collect();

        $invoiceRows = $invoices->map(function (Invoice $inv) use ($patientsMap): array {
            $patient = $patientsMap->get($inv->patient_id);

            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'visit_id' => $inv->visit_id,
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'status' => $inv->status,
                'total_amount' => (float) $inv->total_amount,
                'amount_paid' => (float) $inv->amount_paid,
                'balance_due' => (float) $inv->balance_due,
                'issued_at' => $inv->issued_at?->toIso8601String(),
            ];
        })->values();

        return Inertia::render('Billing::BillingIndex', [
            'visitRows' => $visitRows,
            'invoices' => $invoiceRows,
            'permissions' => [
                'canCreateInvoice' => $request->user()->hasPermission('invoices.create'),
                'canManageVisit' => $request->user()->hasPermission('visits.manage'),
            ],
        ]);
    }

    public function generateInvoice(StoreInvoiceRequest $request, Visit $visit): RedirectResponse
    {
        $invoice = $this->invoiceService->generateFromVisit($request->user(), $visit, $request->validated(), $request);

        return redirect()->route('billing.invoices.show', $invoice->id)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil dibuat.");
    }

    public function showInvoice(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        if ($invoice->clinic_id !== $user->clinic_id) {
            abort(403, 'Invoice berada di luar cakupan klinik Anda.');
        }

        $invoice->load(['items', 'payments.method:id,code,name,method_type', 'payments.cashier:id,name', 'payments.receipt.printLogs', 'payments.refunds.requester:id,name']);
        $patient = $this->patientQuery->findSummary($invoice->clinic_id, $invoice->patient_id);
        $visit = $invoice->visit_id
            ? Visit::query()->where('clinic_id', $invoice->clinic_id)->find($invoice->visit_id)
            : null;

        $paymentMethods = PaymentMethod::query()
            ->where('clinic_id', $invoice->clinic_id)
            ->where('is_active', true)
            ->where('requires_gateway', false)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'method_type']);

        $qrisMethod = PaymentMethod::query()
            ->where('clinic_id', $invoice->clinic_id)
            ->where('code', 'QRIS')
            ->first(['id', 'is_active']);

        $qrisIntents = PaymentIntent::query()
            ->where('clinic_id', $invoice->clinic_id)
            ->where('invoice_id', $invoice->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (PaymentIntent $intent): array => [
                'id' => $intent->id,
                'order_id' => $intent->order_id,
                'amount' => (float) $intent->amount,
                'payment_status' => $intent->payment_status,
                'sync_status' => $intent->sync_status,
                'qr_payload' => $intent->provider_reference['qr_payload'] ?? null,
                'provider_transaction_id' => $intent->provider_transaction_id,
                'expires_at' => $intent->expires_at?->toIso8601String(),
                'paid_at' => $intent->paid_at?->toIso8601String(),
                'last_synced_at' => $intent->last_synced_at?->toIso8601String(),
            ])
            ->values();

        $hasSignedDoctorNote = $visit ? DB::table('medical_records')
            ->where('clinic_id', $invoice->clinic_id)
            ->where('visit_id', $visit->id)
            ->where('record_type', 'doctor_note')
            ->where('status', 'signed')
            ->exists() : false;

        $hasPendingPrescription = $visit ? DB::table('prescriptions')
            ->where('clinic_id', $invoice->clinic_id)
            ->where('visit_id', $visit->id)
            ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
            ->exists() : false;

        $hasPendingLab = $visit ? DB::table('lab_orders')
            ->where('clinic_id', $invoice->clinic_id)
            ->where('visit_id', $visit->id)
            ->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection'])
            ->exists() : false;

        $unbilledCount = 0;
        if ($visit) {
            $invoicedKeys = DB::table('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->where('invoices.clinic_id', $invoice->clinic_id)
                ->where('invoices.visit_id', $visit->id)
                ->whereNotIn('invoices.status', ['void', 'cancelled'])
                ->whereNotNull('invoice_items.source_type')
                ->whereNotNull('invoice_items.source_id')
                ->get(['invoice_items.source_type', 'invoice_items.source_id'])
                ->map(fn ($r): string => "{$r->source_type}:{$r->source_id}")
                ->flip()
                ->all();

            foreach ($this->visitGateway->billableServicesForVisit($invoice->clinic_id, $visit->id) as $s) {
                if (! isset($invoicedKeys["visit_services:{$s['id']}"])) {
                    $unbilledCount++;
                }
            }
            foreach ($this->pharmacyBillingQuery->billableDispensingsForVisit($invoice->clinic_id, $visit->id) as $m) {
                if (! isset($invoicedKeys["dispensing_items:{$m['id']}"])) {
                    $unbilledCount++;
                }
            }
            foreach ($this->laboratoryBillingQuery->billableLabItemsForVisit($invoice->clinic_id, $visit->id) as $l) {
                if (! isset($invoicedKeys["lab_order_items:{$l['id']}"])) {
                    $unbilledCount++;
                }
            }
        }

        return Inertia::render('Billing::InvoiceDetail', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'visit_id' => $invoice->visit_id,
                'status' => $invoice->status,
                'subtotal' => (float) $invoice->subtotal,
                'discount_amount' => (float) $invoice->discount_amount,
                'tax_amount' => (float) $invoice->tax_amount,
                'total_amount' => (float) $invoice->total_amount,
                'amount_paid' => (float) $invoice->amount_paid,
                'balance_due' => (float) $invoice->balance_due,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'void_reason' => $invoice->void_reason,
                'notes' => $invoice->notes,
                'items' => $invoice->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'item_type' => $item->item_type,
                    'item_code' => $item->item_code_snapshot,
                    'description' => $item->description_snapshot,
                    'quantity' => (float) $item->quantity,
                    'unit_name' => $item->unit_name_snapshot,
                    'unit_price' => (float) $item->unit_price,
                    'line_total' => (float) $item->line_total,
                ])->values(),
                'payments' => $invoice->payments->map(fn (Payment $p): array => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'method_name' => $p->method?->name ?? 'Metode',
                    'method_code' => $p->method?->code ?? '-',
                    'amount' => (float) $p->amount,
                    'status' => $p->status,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                    'cashier_name' => $p->cashier?->name ?? 'Kasir',
                    'notes' => $p->notes,
                    'receipt' => $p->receipt ? [
                        'id' => $p->receipt->id,
                        'receipt_number' => $p->receipt->receipt_number,
                        'print_count' => $p->receipt->printLogs->count(),
                    ] : null,
                    'refunded_total' => (float) $p->refunds->where('status', 'succeeded')->sum('amount'),
                    'refunds' => $p->refunds->map(fn ($r): array => [
                        'id' => $r->id,
                        'refund_number' => $r->refund_number,
                        'amount' => (float) $r->amount,
                        'reason' => $r->reason,
                        'status' => $r->status,
                        'processed_at' => $r->processed_at?->toIso8601String(),
                    ])->values(),
                ])->values(),
            ],
            'visit' => $visit ? [
                'id' => $visit->id,
                'visit_number' => $visit->visit_number,
                'status' => $visit->status,
                'has_signed_doctor_note' => $hasSignedDoctorNote,
                'has_pending_prescription' => $hasPendingPrescription,
                'has_pending_lab' => $hasPendingLab,
                'unbilled_count' => $unbilledCount,
            ] : null,
            'patient' => $patient,
            'paymentMethods' => $paymentMethods,
            'qrisConfig' => [
                'enabled' => (bool) ($qrisMethod?->is_active ?? false),
                'method_id' => $qrisMethod?->id,
                'sandbox_mode' => ! $this->midtransGateway->isProduction(),
            ],
            'qrisIntents' => $qrisIntents,
            'hasOpenShift' => $this->shiftService->findOpenShift($user->clinic_id, $user->id) !== null,
            'permissions' => [
                'canPay' => $user->hasPermission('payments.create'),
                'canVoid' => $user->hasPermission('payments.void'),
                'canRefund' => $user->hasPermission('payments.refund'),
                'canManageVisit' => $user->hasPermission('visits.manage'),
                'canCreateInvoice' => $user->hasPermission('invoices.create'),
            ],
        ]);
    }

    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice): RedirectResponse
    {
        $payment = $this->paymentService->recordPayment($request->user(), $invoice, $request->validated(), $request);

        return redirect()->route('billing.invoices.show', $invoice->id)
            ->with('success', "Pembayaran {$payment->payment_number} berhasil dicatat dan struk diterbitkan.");
    }

    public function createQrisIntent(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
        ], [
            'amount.required' => 'Masukkan nominal tagihan QRIS.',
            'amount.gt' => 'Nominal QRIS harus lebih dari Rp 0.',
        ]);

        $intent = $this->qrisPaymentService->createIntent(
            $request->user(),
            $invoice,
            (float) $validated['amount'],
            $request,
        );

        return redirect()->route('billing.invoices.show', $invoice->id)
            ->with('success', "Tagihan QRIS {$intent->order_id} berhasil dibuat. Menunggu pembayaran dari pasien.");
    }

    public function syncQris(Request $request): RedirectResponse
    {
        $summary = $this->cloudSyncService->syncClinic($request->user()->clinic_id, $request->user());

        $message = "Sinkronisasi QRIS selesai: {$summary['synced']} disinkronkan";
        if ($summary['needs_review'] > 0) {
            $message .= ", {$summary['needs_review']} perlu tinjauan manual";
        }
        if ($summary['failed'] > 0) {
            $message .= ", {$summary['failed']} gagal";
        }

        return back()->with('success', $message.'.');
    }

    public function simulateQrisPaid(Request $request, PaymentIntent $paymentIntent): RedirectResponse
    {
        $result = $this->qrisPaymentService->simulateSandboxPaid($request->user(), $paymentIntent, $request);

        return redirect()->route('billing.invoices.show', $paymentIntent->invoice_id)
            ->with('success', "Simulasi webhook sandbox ({$result['webhook']['status']}) selesai. Sinkronisasi: {$result['sync']['synced']} transaksi diperbarui.");
    }

    public function showReceipt(Request $request, Receipt $receipt): Response
    {
        if ($receipt->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Struk berada di luar cakupan klinik Anda.');
        }

        $receipt->load(['payment.method:id,name,code', 'payment.cashier:id,name', 'payment.invoice.items', 'printLogs.printer:id,name']);
        $payment = $receipt->payment;
        $invoice = $payment->invoice;
        $clinic = Clinic::query()->find($receipt->clinic_id);
        $patient = DB::table('patients')->where('id', $invoice->patient_id)->first(['patient_number', 'full_name']);
        $reprintCount = $receipt->printLogs->where('print_type', 'reprint')->count();

        return Inertia::render('Billing::ReceiptPrint', [
            'clinic' => [
                'name' => $clinic?->name ?? '[NAMA KLINIK]',
                'address' => $clinic?->address,
                'phone' => $clinic?->phone,
            ],
            'receipt' => [
                'id' => $receipt->id,
                'receipt_number' => $receipt->receipt_number,
                'generated_at' => $receipt->generated_at?->toIso8601String(),
                'reprint_count' => $reprintCount,
                'is_reprint' => $reprintCount > 0,
            ],
            'payment' => [
                'payment_number' => $payment->payment_number,
                'method_name' => $payment->method?->name ?? '-',
                'amount' => (float) $payment->amount,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'cashier_name' => $payment->cashier?->name ?? 'Kasir',
            ],
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'subtotal' => (float) $invoice->subtotal,
                'discount_amount' => (float) $invoice->discount_amount,
                'total_amount' => (float) $invoice->total_amount,
                'amount_paid' => (float) $invoice->amount_paid,
                'balance_due' => (float) $invoice->balance_due,
                'status' => $invoice->status,
                'items' => $invoice->items->map(fn ($i): array => [
                    'description' => $i->description_snapshot,
                    'quantity' => (float) $i->quantity,
                    'unit_name' => $i->unit_name_snapshot,
                    'unit_price' => (float) $i->unit_price,
                    'line_total' => (float) $i->line_total,
                ])->values(),
            ],
            'patient' => [
                'patient_number' => $patient?->patient_number ?? '-',
                'full_name' => $patient?->full_name ?? 'Pasien',
            ],
            'printLogs' => $receipt->printLogs->map(fn ($log): array => [
                'id' => $log->id,
                'print_type' => $log->print_type,
                'printer_name' => $log->printer?->name ?? 'Sistem',
                'printed_at' => $log->printed_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function reprintReceipt(Request $request, Receipt $receipt): RedirectResponse
    {
        $this->paymentService->reprintReceipt($request->user(), $receipt, $request->input('notes'), $request);

        return redirect()->route('billing.receipts.show', $receipt->id)
            ->with('success', 'Log cetak ulang struk tercatat tanpa membuat transaksi pembayaran baru.');
    }

    public function voidInvoice(VoidInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->invoiceService->voidInvoice($request->user(), $invoice, (string) $request->validated('reason'), $request);

        return redirect()->route('billing.invoices.show', $invoice->id)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil dibatalkan (void).");
    }

    public function processRefund(ProcessRefundRequest $request, Payment $payment): RedirectResponse
    {
        $refund = $this->paymentService->processRefund(
            $request->user(),
            $payment,
            (float) $request->validated('amount'),
            (string) $request->validated('reason'),
            $request,
        );

        return redirect()->route('billing.invoices.show', $payment->invoice_id)
            ->with('success', "Refund {$refund->refund_number} berhasil diproses.");
    }

    public function completeVisit(Request $request, Visit $visit): RedirectResponse
    {
        if (! $request->user()->hasPermission('visits.manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyelesaikan kunjungan.');
        }

        $this->visitGateway->completeVisitIfEligible($request->user()->clinic_id, $visit->id, $request->user());

        return back()->with('success', "Kunjungan {$visit->visit_number} telah selesai.");
    }
}
