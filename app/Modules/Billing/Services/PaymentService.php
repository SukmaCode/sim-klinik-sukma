<?php

namespace App\Modules\Billing\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\ReceiptPrintLog;
use App\Modules\Billing\Models\Refund;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Pembayaran lokal (Tunai & Transfer Bank) dengan dukungan partial & split payment.
     *
     * @param  array{payment_method_id: string, amount: float|int|string, notes?: ?string, idempotency_key?: ?string}  $data
     */
    public function recordPayment(User $actor, Invoice $invoice, array $data, ?Request $request = null): Payment
    {
        if ($invoice->clinic_id !== $actor->clinic_id) {
            abort(403, 'Invoice berada di luar cakupan klinik Anda.');
        }

        $amount = round((float) $data['amount'], 0);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih dari Rp 0.']);
        }

        return DB::transaction(function () use ($actor, $invoice, $data, $amount, $request): Payment {
            $lockedInvoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedInvoice->status, ['void', 'cancelled', 'paid'], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice ini sudah lunas atau dibatalkan sehingga tidak dapat menerima pembayaran.',
                ]);
            }

            if ($amount > $lockedInvoice->balance_due) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran tidak boleh melebihi sisa tagihan (Rp '.number_format($lockedInvoice->balance_due, 0, ',', '.').').',
                ]);
            }

            $method = PaymentMethod::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where('id', $data['payment_method_id'])
                ->where('is_active', true)
                ->first();

            if (! $method) {
                throw ValidationException::withMessages([
                    'payment_method_id' => 'Metode pembayaran tidak aktif atau tidak ditemukan.',
                ]);
            }

            if ($method->requires_gateway) {
                throw ValidationException::withMessages([
                    'payment_method_id' => 'Gunakan alur QRIS Dinamis untuk metode pembayaran gateway.',
                ]);
            }

            // Wajib NULL (bukan string kosong '') karena unique index pada kolom opsional ini
            $idempotencyKey = ! empty($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;

            $openShift = CashierShift::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where('cashier_user_id', $actor->id)
                ->where('status', 'open')
                ->first();

            if (! $openShift) {
                throw ValidationException::withMessages([
                    'shift' => 'Kasir wajib membuka sesi kasir terlebih dahulu sebelum menerima pembayaran.',
                ]);
            }

            $payPrefix = 'PAY-'.now()->format('Ymd').'-';
            $paymentNumber = $this->numberGenerator->next('payments', 'payment_number', $actor->clinic_id, $payPrefix);

            $payment = Payment::query()->create([
                'clinic_id' => $actor->clinic_id,
                'invoice_id' => $lockedInvoice->id,
                'payment_method_id' => $method->id,
                'cashier_shift_id' => $openShift->id,
                'payment_number' => $paymentNumber,
                'provider' => null,
                'provider_transaction_id' => null,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => 'IDR',
                'status' => 'paid',
                'paid_at' => now(),
                'processed_by' => $actor->id,
                'provider_payload' => [],
                'notes' => $data['notes'] ?? null,
            ]);

            $newAmountPaid = round($lockedInvoice->amount_paid + $amount, 0);
            $newBalanceDue = max(0, round($lockedInvoice->total_amount - $newAmountPaid, 0));
            $newStatus = $newBalanceDue <= 0 ? 'paid' : 'partially_paid';

            $lockedInvoice->forceFill([
                'amount_paid' => $newAmountPaid,
                'balance_due' => $newBalanceDue,
                'status' => $newStatus,
            ])->save();

            $rcpPrefix = 'RCP-'.now()->format('Ymd').'-';
            $receiptNumber = $this->numberGenerator->next('receipts', 'receipt_number', $actor->clinic_id, $rcpPrefix);

            $receipt = Receipt::query()->create([
                'clinic_id' => $actor->clinic_id,
                'payment_id' => $payment->id,
                'receipt_number' => $receiptNumber,
                'generated_at' => now(),
                'generated_by' => $actor->id,
            ]);

            ReceiptPrintLog::query()->create([
                'receipt_id' => $receipt->id,
                'printed_by' => $actor->id,
                'print_type' => 'original',
                'printed_at' => now(),
                'notes' => 'Penerbitan struk asli saat pembayaran',
            ]);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'payment.recorded',
                recordType: 'payments',
                recordId: $payment->id,
                newValues: [
                    'payment_number' => $paymentNumber,
                    'invoice_number' => $lockedInvoice->invoice_number,
                    'method' => $method->code,
                    'amount' => $amount,
                    'invoice_status' => $newStatus,
                ],
                request: $request,
            );

            return $payment->load('receipt');
        });
    }

    public function reprintReceipt(User $actor, Receipt $receipt, ?string $notes = null, ?Request $request = null): ReceiptPrintLog
    {
        if ($receipt->clinic_id !== $actor->clinic_id) {
            abort(403, 'Struk berada di luar cakupan klinik Anda.');
        }

        $log = ReceiptPrintLog::query()->create([
            'receipt_id' => $receipt->id,
            'printed_by' => $actor->id,
            'print_type' => 'reprint',
            'printed_at' => now(),
            'notes' => $notes ?? 'Cetak ulang struk tanpa transaksi baru',
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'billing',
            action: 'receipt.reprinted',
            recordType: 'receipts',
            recordId: $receipt->id,
            newValues: ['receipt_number' => $receipt->receipt_number, 'print_type' => 'reprint'],
            request: $request,
        );

        return $log;
    }

    public function processRefund(User $actor, Payment $payment, float $amount, string $reason, ?Request $request = null): Refund
    {
        if ($payment->clinic_id !== $actor->clinic_id) {
            abort(403, 'Pembayaran berada di luar cakupan klinik Anda.');
        }

        $roundedAmount = round($amount, 0);
        if ($roundedAmount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal refund harus lebih dari Rp 0.']);
        }

        return DB::transaction(function () use ($actor, $payment, $roundedAmount, $reason, $request): Refund {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice = Invoice::query()->whereKey($lockedPayment->invoice_id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedPayment->status, ['paid', 'partially_refunded'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini tidak dapat di-refund.',
                ]);
            }

            $existingRefunds = (float) Refund::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', 'succeeded')
                ->sum('amount');

            $refundable = round($lockedPayment->amount - $existingRefunds, 0);
            if ($roundedAmount > $refundable) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal refund melebihi sisa dana yang dapat dikembalikan (Rp '.number_format($refundable, 0, ',', '.').').',
                ]);
            }

            $prefix = 'RFD-'.now()->format('Ymd').'-';
            $refundNumber = $this->numberGenerator->next('refunds', 'refund_number', $actor->clinic_id, $prefix);

            $refund = Refund::query()->create([
                'clinic_id' => $actor->clinic_id,
                'payment_id' => $lockedPayment->id,
                'refund_number' => $refundNumber,
                'amount' => $roundedAmount,
                'status' => 'succeeded',
                'reason' => $reason,
                'requested_by' => $actor->id,
                'approved_by' => $actor->id,
                'processed_at' => now(),
                'provider_response' => [],
            ]);

            $totalRefunded = round($existingRefunds + $roundedAmount, 0);
            $lockedPayment->forceFill([
                'status' => $totalRefunded >= $lockedPayment->amount ? 'refunded' : 'partially_refunded',
            ])->save();

            $newAmountPaid = max(0, round($lockedInvoice->amount_paid - $roundedAmount, 0));
            $newBalanceDue = max(0, round($lockedInvoice->total_amount - $newAmountPaid, 0));
            $newInvoiceStatus = $newAmountPaid <= 0 ? 'open' : ($newBalanceDue <= 0 ? 'paid' : 'partially_paid');

            $lockedInvoice->forceFill([
                'amount_paid' => $newAmountPaid,
                'balance_due' => $newBalanceDue,
                'status' => $newInvoiceStatus,
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'payment.refunded',
                recordType: 'refunds',
                recordId: $refund->id,
                newValues: [
                    'refund_number' => $refundNumber,
                    'payment_number' => $lockedPayment->payment_number,
                    'amount' => $roundedAmount,
                    'invoice_status' => $newInvoiceStatus,
                ],
                reason: $reason,
                request: $request,
            );

            return $refund;
        });
    }
}
