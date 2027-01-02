<?php

namespace App\Modules\Billing\Services;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Cloud\Models\CloudClinic;
use App\Modules\Billing\Cloud\Models\CloudPaymentIntent;
use App\Modules\Billing\Cloud\Services\CloudPaymentService;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\LocalPaymentSyncAttempt;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentIntent;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\PaymentSyncLog;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\ReceiptPrintLog;
use App\Support\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class CloudPaymentSyncService
{
    public function __construct(
        private readonly CloudPaymentService $cloudService,
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array{synced: int, skipped: int, needs_review: int, failed: int} */
    public function syncClinic(string $clinicId, ?User $actor = null): array
    {
        $summary = [
            'synced' => 0,
            'skipped' => 0,
            'needs_review' => 0,
            'failed' => 0,
        ];

        $clinic = Clinic::query()->find($clinicId);
        if (! $clinic) {
            return $summary;
        }

        $pendingItems = $this->fetchPendingFromCloud($clinic);
        if ($pendingItems === null) {
            return $summary;
        }

        $cloudClinic = $this->isHttpMode()
            ? null
            : CloudClinic::query()->where('clinic_code', $clinic->clinic_code)->first();

        foreach ($pendingItems as $item) {
            $cloudIntentId = (string) ($item['id'] ?? '');
            $orderId = (string) ($item['order_id'] ?? '');

            $localIntent = PaymentIntent::query()
                ->where('clinic_id', $clinicId)
                ->where(function ($query) use ($cloudIntentId, $orderId): void {
                    if ($cloudIntentId !== '') {
                        $query->where('cloud_payment_intent_id', $cloudIntentId);
                    }
                    if ($orderId !== '') {
                        $query->orWhere('order_id', $orderId);
                    }
                })
                ->first();

            if (! $localIntent) {
                $summary['skipped']++;

                continue;
            }

            $syncLog = PaymentSyncLog::query()->create([
                'payment_intent_id' => $localIntent->id,
                'direction' => 'cloud_to_local',
                'event_reference' => ! empty($item['provider_transaction_id']) ? (string) $item['provider_transaction_id'] : $orderId,
                'status' => 'started',
                'request_id' => (string) Str::uuid(),
                'started_at' => now(),
            ]);

            try {
                $result = DB::transaction(function () use ($clinicId, $localIntent, $item, $actor): array {
                    $lockedIntent = PaymentIntent::query()->whereKey($localIntent->id)->lockForUpdate()->firstOrFail();
                    $lockedInvoice = Invoice::query()->whereKey($lockedIntent->invoice_id)->lockForUpdate()->firstOrFail();

                    $cloudStatus = (string) ($item['payment_status'] ?? 'pending');
                    $providerTxnId = ! empty($item['provider_transaction_id']) ? (string) $item['provider_transaction_id'] : null;

                    $lockedIntent->forceFill([
                        'cloud_payment_intent_id' => (string) ($item['id'] ?? $lockedIntent->cloud_payment_intent_id),
                        'provider_transaction_id' => $providerTxnId ?: $lockedIntent->provider_transaction_id,
                        'payment_status' => $cloudStatus,
                        'paid_at' => $cloudStatus === 'paid'
                            ? (! empty($item['paid_at']) ? now()->parse((string) $item['paid_at']) : ($lockedIntent->paid_at ?? now()))
                            : $lockedIntent->paid_at,
                        'last_synced_at' => now(),
                    ]);

                    if ($cloudStatus === 'needs_review') {
                        $lockedIntent->sync_status = 'needs_review';
                        $lockedIntent->save();

                        return ['needs_review' => true, 'payment' => null];
                    }

                    $createdOrExistingPayment = null;

                    if ($cloudStatus === 'paid') {
                        $createdOrExistingPayment = Payment::query()
                            ->where('payment_intent_id', $lockedIntent->id)
                            ->when($providerTxnId !== null, fn ($q) => $q->orWhere(function ($nested) use ($providerTxnId): void {
                                $nested->where('provider', 'midtrans')
                                    ->where('provider_transaction_id', $providerTxnId);
                            }))
                            ->first();

                        if (! $createdOrExistingPayment) {
                            if (in_array($lockedInvoice->status, ['void', 'cancelled'], true)
                                || $lockedIntent->amount > ($lockedInvoice->balance_due + 0.01)) {
                                $lockedIntent->payment_status = 'needs_review';
                                $lockedIntent->sync_status = 'needs_review';
                                $lockedIntent->save();

                                $this->auditLogger->logActivity(
                                    clinicId: $clinicId,
                                    actorUserId: $actor?->id,
                                    module: 'billing',
                                    action: 'payment.sync_needs_review',
                                    recordType: 'payment_intents',
                                    recordId: $lockedIntent->id,
                                    newValues: [
                                        'invoice_status' => $lockedInvoice->status,
                                        'invoice_balance_due' => $lockedInvoice->balance_due,
                                        'intent_amount' => $lockedIntent->amount,
                                    ],
                                );

                                return ['needs_review' => true, 'payment' => null];
                            }

                            $qrisMethod = PaymentMethod::query()
                                ->where('clinic_id', $clinicId)
                                ->where('code', 'QRIS')
                                ->firstOrFail();

                            $ref = $lockedIntent->provider_reference ?? [];
                            $candidateShiftId = ! empty($ref['cashier_shift_id']) ? (string) $ref['cashier_shift_id'] : null;
                            $validShiftId = ($candidateShiftId && CashierShift::query()->whereKey($candidateShiftId)->exists())
                                ? $candidateShiftId
                                : null;
                            $processedBy = $actor?->id ?? (! empty($ref['created_by']) ? (string) $ref['created_by'] : null);

                            $payPrefix = 'PAY-'.now()->format('Ymd').'-';
                            $paymentNumber = $this->numberGenerator->next('payments', 'payment_number', $clinicId, $payPrefix);

                            $createdOrExistingPayment = Payment::query()->create([
                                'clinic_id' => $clinicId,
                                'invoice_id' => $lockedInvoice->id,
                                'payment_method_id' => $qrisMethod->id,
                                'cashier_shift_id' => $validShiftId,
                                'payment_intent_id' => $lockedIntent->id,
                                'payment_number' => $paymentNumber,
                                'provider' => 'midtrans',
                                'provider_transaction_id' => $providerTxnId,
                                'idempotency_key' => 'qris-intent:'.$lockedIntent->id,
                                'amount' => $lockedIntent->amount,
                                'currency' => $lockedIntent->currency,
                                'status' => 'paid',
                                'paid_at' => $lockedIntent->paid_at ?? now(),
                                'processed_by' => $processedBy,
                                'provider_payload' => [
                                    'order_id' => $lockedIntent->order_id,
                                    'cloud_payment_intent_id' => $lockedIntent->cloud_payment_intent_id,
                                ],
                                'notes' => 'Sinkronisasi otomatis QRIS Dinamis',
                            ]);

                            $newAmountPaid = round($lockedInvoice->amount_paid + $lockedIntent->amount, 0);
                            $newBalanceDue = max(0, round($lockedInvoice->total_amount - $newAmountPaid, 0));
                            $newInvoiceStatus = $newBalanceDue <= 0 ? 'paid' : 'partially_paid';

                            $lockedInvoice->forceFill([
                                'amount_paid' => $newAmountPaid,
                                'balance_due' => $newBalanceDue,
                                'status' => $newInvoiceStatus,
                            ])->save();

                            $rcpPrefix = 'RCP-'.now()->format('Ymd').'-';
                            $receiptNumber = $this->numberGenerator->next('receipts', 'receipt_number', $clinicId, $rcpPrefix);

                            $receipt = Receipt::query()->create([
                                'clinic_id' => $clinicId,
                                'payment_id' => $createdOrExistingPayment->id,
                                'receipt_number' => $receiptNumber,
                                'generated_at' => now(),
                                'generated_by' => $processedBy,
                            ]);

                            ReceiptPrintLog::query()->create([
                                'receipt_id' => $receipt->id,
                                'printed_by' => $processedBy,
                                'print_type' => 'original',
                                'printed_at' => now(),
                                'notes' => 'Penerbitan struk otomatis dari sinkronisasi QRIS',
                            ]);

                            $this->auditLogger->logActivity(
                                clinicId: $clinicId,
                                actorUserId: $processedBy,
                                module: 'billing',
                                action: 'payment.qris_synced',
                                recordType: 'payments',
                                recordId: $createdOrExistingPayment->id,
                                newValues: [
                                    'payment_number' => $paymentNumber,
                                    'order_id' => $lockedIntent->order_id,
                                    'amount' => $lockedIntent->amount,
                                    'invoice_status' => $newInvoiceStatus,
                                ],
                            );
                        }
                    }

                    $lockedIntent->sync_status = 'synced';
                    $lockedIntent->save();

                    return ['needs_review' => false, 'payment' => $createdOrExistingPayment];
                });

                if ($result['needs_review']) {
                    $syncLog->forceFill([
                        'status' => 'needs_review',
                        'error_code' => 'NEEDS_REVIEW',
                        'error_message' => 'Transaksi memerlukan tinjauan manual kasir/owner.',
                        'finished_at' => now(),
                    ])->save();
                    $summary['needs_review']++;

                    continue;
                }

                // Acknowledge to Cloud ONLY AFTER local DB commit succeeds
                $this->acknowledgeWithCloud(
                    cloudClinic: $cloudClinic,
                    cloudIntentId: $cloudIntentId,
                    payment: $result['payment'],
                );

                LocalPaymentSyncAttempt::query()->create([
                    'payment_sync_log_id' => $syncLog->id,
                    'attempt_number' => 1,
                    'attempted_at' => now(),
                    'result' => 'succeeded',
                ]);

                $syncLog->forceFill([
                    'status' => 'succeeded',
                    'finished_at' => now(),
                ])->save();

                $summary['synced']++;
            } catch (Throwable $e) {
                LocalPaymentSyncAttempt::query()->create([
                    'payment_sync_log_id' => $syncLog->id,
                    'attempt_number' => 1,
                    'attempted_at' => now(),
                    'result' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);

                $syncLog->forceFill([
                    'status' => 'failed',
                    'error_code' => 'SYNC_EXCEPTION',
                    'error_message' => $e->getMessage(),
                    'finished_at' => now(),
                ])->save();

                $failedCount = PaymentSyncLog::query()
                    ->where('payment_intent_id', $localIntent->id)
                    ->where('status', 'failed')
                    ->count();

                $localIntent->forceFill([
                    'sync_status' => $failedCount >= 5 ? 'needs_review' : 'failed',
                ])->save();

                if (! $this->isHttpMode() && $cloudIntentId !== '') {
                    try {
                        $cloudIntent = CloudPaymentIntent::query()->find($cloudIntentId);
                        if ($cloudIntent) {
                            $this->cloudService->recordSyncAttempt($cloudIntent, 'failed', $syncLog->request_id, 'LOCAL_SYNC_ERROR', $e->getMessage());
                            if ($failedCount >= 5) {
                                $cloudIntent->forceFill(['sync_status' => 'needs_review'])->save();
                            }
                        }
                    } catch (Throwable) {
                        // Cloud unreachable during error logging
                    }
                }

                $summary['failed']++;
            }
        }

        return $summary;
    }

    private function isHttpMode(): bool
    {
        return (string) config('services.cloud_payment.mode', 'in_process') === 'http'
            && rtrim((string) config('services.cloud_payment.base_url', ''), '/') !== '';
    }

    /** @return list<array<string, mixed>>|null */
    private function fetchPendingFromCloud(Clinic $clinic): ?array
    {
        if ($this->isHttpMode()) {
            $baseUrl = rtrim((string) config('services.cloud_payment.base_url', ''), '/');
            $response = Http::withHeaders([
                'X-Clinic-Client-Key' => (string) config('services.cloud_payment.api_key', ''),
            ])->acceptJson()->timeout(10)->get($baseUrl.'/api/cloud/v1/payment-intents/pending-sync');

            if (! $response->successful()) {
                return null;
            }

            return (array) $response->json('data', []);
        }

        try {
            $cloudClinic = CloudClinic::query()->where('clinic_code', $clinic->clinic_code)->first();
            if (! $cloudClinic) {
                return [];
            }

            return $this->cloudService->pendingSyncIntents($cloudClinic)->map(fn (CloudPaymentIntent $intent): array => [
                'id' => $intent->id,
                'order_id' => $intent->order_id,
                'local_invoice_id' => $intent->local_invoice_id,
                'provider' => $intent->provider,
                'provider_transaction_id' => $intent->provider_transaction_id,
                'amount' => $intent->amount,
                'currency' => $intent->currency,
                'payment_status' => $intent->payment_status,
                'sync_status' => $intent->sync_status,
                'paid_at' => $intent->paid_at?->toIso8601String(),
            ])->all();
        } catch (Throwable) {
            return null;
        }
    }

    private function acknowledgeWithCloud(?CloudClinic $cloudClinic, string $cloudIntentId, ?Payment $payment): void
    {
        $payload = [
            'acknowledgement_key' => 'ack:'.$cloudIntentId,
            'local_payment_id' => $payment?->id,
            'local_payment_number' => $payment?->payment_number,
        ];

        if ($this->isHttpMode()) {
            $baseUrl = rtrim((string) config('services.cloud_payment.base_url', ''), '/');
            Http::withHeaders([
                'X-Clinic-Client-Key' => (string) config('services.cloud_payment.api_key', ''),
            ])->acceptJson()->timeout(10)->post($baseUrl."/api/cloud/v1/payment-intents/{$cloudIntentId}/ack", $payload)->throw();

            return;
        }

        if (! $cloudClinic || $cloudIntentId === '') {
            return;
        }

        $cloudIntent = CloudPaymentIntent::query()->find($cloudIntentId);
        if ($cloudIntent) {
            $this->cloudService->acknowledgeSync($cloudClinic, $cloudIntent, $payload);
        }
    }
}
