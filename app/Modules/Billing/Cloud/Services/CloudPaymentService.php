<?php

namespace App\Modules\Billing\Cloud\Services;

use App\Modules\Billing\Cloud\Models\CloudAuditLog;
use App\Modules\Billing\Cloud\Models\CloudClinic;
use App\Modules\Billing\Cloud\Models\CloudPaymentIntent;
use App\Modules\Billing\Cloud\Models\CloudPaymentSyncAttempt;
use App\Modules\Billing\Cloud\Models\ServiceClient;
use App\Modules\Billing\Cloud\Models\SyncAcknowledgement;
use App\Modules\Billing\Cloud\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class CloudPaymentService
{
    public function __construct(
        private readonly MidtransQrisGateway $gateway,
    ) {}

    /** @param array{local_invoice_id: string, local_invoice_number: string, order_id: string, amount: float|int|string, currency?: string} $data */
    public function registerIntent(
        CloudClinic $clinic,
        array $data,
        ?ServiceClient $client = null,
        ?string $ip = null,
    ): CloudPaymentIntent {
        $orderId = trim((string) $data['order_id']);
        $amount = round((float) $data['amount'], 2);
        $currency = strtoupper((string) ($data['currency'] ?? 'IDR'));

        $existing = CloudPaymentIntent::query()
            ->where('clinic_id', $clinic->id)
            ->where('order_id', $orderId)
            ->first();

        if ($existing) {
            return $existing;
        }

        $charge = $this->gateway->createQrisCharge($orderId, $amount, $clinic->display_name);

        $intent = CloudPaymentIntent::query()->create([
            'clinic_id' => $clinic->id,
            'local_invoice_id' => (string) $data['local_invoice_id'],
            'local_invoice_number' => (string) $data['local_invoice_number'],
            'order_id' => $orderId,
            'provider' => 'midtrans',
            'provider_transaction_id' => $charge['provider_transaction_id'] ?: null,
            'amount' => $amount,
            'currency' => $currency,
            'payment_status' => 'pending',
            'sync_status' => 'pending',
            'provider_payment_reference' => $charge['provider_reference'],
            'checkout_url' => $charge['checkout_url'],
            'qr_payload' => $charge['qr_payload'],
            'expires_at' => $charge['expires_at'],
        ]);

        $this->audit(
            clinicId: $clinic->id,
            actorType: $client ? 'service_client' : 'system',
            actorId: $client?->id,
            action: 'cloud_intent.registered',
            entityType: 'cloud_payment_intents',
            entityId: $intent->id,
            metadata: [
                'order_id' => $intent->order_id,
                'local_invoice_number' => $intent->local_invoice_number,
                'amount' => $intent->amount,
                'mode' => $charge['provider_reference']['mode'] ?? 'unknown',
            ],
            ip: $ip,
        );

        return $intent;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, status: string, event_id: string, payment_status?: string}
     */
    public function handleMidtransWebhook(array $payload, string $rawBody, ?string $ip = null): array
    {
        $payloadHash = hash('sha256', $rawBody);
        $txnId = ! empty($payload['transaction_id']) ? trim((string) $payload['transaction_id']) : null;
        $txnStatus = strtolower(trim((string) ($payload['transaction_status'] ?? 'unknown')));
        $statusCode = trim((string) ($payload['status_code'] ?? ''));

        $providerEventId = $txnId !== null
            ? "{$txnId}:{$txnStatus}:{$statusCode}"
            : $payloadHash;

        $redacted = [
            'order_id' => $payload['order_id'] ?? null,
            'transaction_id' => $txnId,
            'transaction_status' => $txnStatus,
            'status_code' => $statusCode,
            'gross_amount' => $payload['gross_amount'] ?? null,
            'currency' => $payload['currency'] ?? null,
            'payment_type' => $payload['payment_type'] ?? null,
            'settlement_time' => $payload['settlement_time'] ?? null,
            'fraud_status' => $payload['fraud_status'] ?? null,
        ];

        $existing = WebhookEvent::query()
            ->where('provider', 'midtrans')
            ->where('provider_event_id', $providerEventId)
            ->first();

        if ($existing) {
            return [
                'http_status' => 200,
                'status' => 'duplicate_ignored',
                'event_id' => $existing->id,
            ];
        }

        $signatureValid = $this->gateway->verifySignature($payload);

        // Persist raw encrypted webhook BEFORE returning response to provider
        $event = WebhookEvent::query()->create([
            'provider' => 'midtrans',
            'provider_event_id' => $providerEventId,
            'event_type' => "midtrans.{$txnStatus}",
            'provider_transaction_id' => $txnId,
            'signature_verified' => $signatureValid,
            'verification_method' => 'midtrans_sha512',
            'payload_hash' => $payloadHash,
            'payload_redacted' => $redacted,
            'raw_payload_ciphertext' => Crypt::encryptString($rawBody),
            'processing_status' => $signatureValid ? 'verified' : 'failed',
            'received_at' => now(),
            'error_code' => $signatureValid ? null : 'INVALID_SIGNATURE',
            'error_message' => $signatureValid ? null : 'Verifikasi signature SHA-512 Midtrans gagal.',
        ]);

        if (! $signatureValid) {
            $event->forceFill(['processed_at' => now()])->save();

            $this->audit(
                clinicId: null,
                actorType: 'system',
                actorId: null,
                action: 'webhook.signature_rejected',
                entityType: 'webhook_events',
                entityId: $event->id,
                metadata: ['order_id' => $payload['order_id'] ?? null, 'provider_event_id' => $providerEventId],
                ip: $ip,
            );

            return [
                'http_status' => 401,
                'status' => 'invalid_signature',
                'event_id' => $event->id,
            ];
        }

        $orderId = trim((string) ($payload['order_id'] ?? ''));
        $intent = $orderId !== ''
            ? CloudPaymentIntent::query()->where('order_id', $orderId)->first()
            : null;

        if (! $intent) {
            $event->forceFill([
                'processing_status' => 'needs_review',
                'processed_at' => now(),
                'error_code' => 'INTENT_NOT_FOUND',
                'error_message' => "Order ID {$orderId} tidak ditemukan pada cloud_payment_intents.",
            ])->save();

            return [
                'http_status' => 200,
                'status' => 'intent_not_found',
                'event_id' => $event->id,
            ];
        }

        $event->forceFill([
            'clinic_id' => $intent->clinic_id,
            'payment_intent_id' => $intent->id,
        ])->save();

        $fraudStatus = strtolower(trim((string) ($payload['fraud_status'] ?? 'accept')));
        $mappedStatus = $this->mapMidtransStatus($txnStatus, $fraudStatus);

        // Out-of-order protection: never downgrade an already paid intent
        if ($intent->payment_status === 'paid' && $mappedStatus !== 'paid') {
            $event->forceFill([
                'processing_status' => 'ignored',
                'processed_at' => now(),
                'error_code' => 'OUT_OF_ORDER_IGNORED',
                'error_message' => "Status {$mappedStatus} diabaikan karena intent sudah berstatus paid.",
            ])->save();

            return [
                'http_status' => 200,
                'status' => 'out_of_order_ignored',
                'event_id' => $event->id,
                'payment_status' => $intent->payment_status,
            ];
        }

        $grossAmount = (float) ($payload['gross_amount'] ?? -1);
        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'IDR')));
        $amountMatches = abs($grossAmount - (float) $intent->amount) < 0.01;
        $currencyMatches = $currency === strtoupper($intent->currency);

        if (! $amountMatches || ! $currencyMatches) {
            $intent->forceFill([
                'payment_status' => 'needs_review',
                'sync_status' => 'needs_review',
                'last_event_received_at' => now(),
            ])->save();

            $event->forceFill([
                'processing_status' => 'needs_review',
                'processed_at' => now(),
                'error_code' => 'AMOUNT_OR_CURRENCY_MISMATCH',
                'error_message' => "Nominal/mata uang webhook ({$currency} {$grossAmount}) tidak cocok dengan intent ({$intent->currency} {$intent->amount}).",
            ])->save();

            $this->audit(
                clinicId: $intent->clinic_id,
                actorType: 'system',
                actorId: null,
                action: 'webhook.amount_mismatch',
                entityType: 'cloud_payment_intents',
                entityId: $intent->id,
                metadata: [
                    'expected_amount' => $intent->amount,
                    'received_amount' => $grossAmount,
                    'expected_currency' => $intent->currency,
                    'received_currency' => $currency,
                ],
                ip: $ip,
            );

            return [
                'http_status' => 200,
                'status' => 'needs_review',
                'event_id' => $event->id,
                'payment_status' => 'needs_review',
            ];
        }

        $intent->forceFill([
            'payment_status' => $mappedStatus,
            'provider_transaction_id' => $txnId ?: $intent->provider_transaction_id,
            'paid_at' => $mappedStatus === 'paid' ? ($intent->paid_at ?? now()) : $intent->paid_at,
            'last_event_received_at' => now(),
            'sync_status' => $intent->sync_status === 'synced' ? 'synced' : 'pending',
        ])->save();

        $event->forceFill([
            'processing_status' => 'processed',
            'processed_at' => now(),
        ])->save();

        $this->audit(
            clinicId: $intent->clinic_id,
            actorType: 'system',
            actorId: null,
            action: 'webhook.processed',
            entityType: 'cloud_payment_intents',
            entityId: $intent->id,
            metadata: [
                'order_id' => $intent->order_id,
                'provider_event_id' => $providerEventId,
                'payment_status' => $mappedStatus,
            ],
            ip: $ip,
        );

        return [
            'http_status' => 200,
            'status' => 'processed',
            'event_id' => $event->id,
            'payment_status' => $mappedStatus,
        ];
    }

    /** @return Collection<int, CloudPaymentIntent> */
    public function pendingSyncIntents(CloudClinic $clinic, int $limit = 50): Collection
    {
        return CloudPaymentIntent::query()
            ->where('clinic_id', $clinic->id)
            ->whereIn('sync_status', ['pending', 'failed'])
            ->whereIn('payment_status', ['paid', 'failed', 'expired', 'cancelled', 'needs_review'])
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }

    public function recordSyncAttempt(
        CloudPaymentIntent $intent,
        string $status,
        ?string $requestId = null,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): CloudPaymentSyncAttempt {
        $nextAttempt = (int) CloudPaymentSyncAttempt::query()
            ->where('payment_intent_id', $intent->id)
            ->max('attempt_number') + 1;

        return CloudPaymentSyncAttempt::query()->create([
            'payment_intent_id' => $intent->id,
            'attempt_number' => $nextAttempt,
            'request_id' => $requestId,
            'status' => $status,
            'started_at' => now(),
            'finished_at' => now(),
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'response_metadata' => [],
        ]);
    }

    /**
     * @param  array{acknowledgement_key: string, local_payment_id?: ?string, local_payment_number?: ?string}  $data
     */
    public function acknowledgeSync(
        CloudClinic $clinic,
        CloudPaymentIntent $intent,
        array $data,
        ?ServiceClient $client = null,
        ?string $ip = null,
    ): CloudPaymentIntent {
        if ($intent->clinic_id !== $clinic->id) {
            abort(403, 'Intent berada di luar cakupan klinik.');
        }

        // sync_acknowledgements.local_payment_id & local_payment_number are NOT NULL in cloud schema
        if (! empty($data['local_payment_id']) && ! empty($data['local_payment_number'])) {
            SyncAcknowledgement::query()->firstOrCreate(
                ['payment_intent_id' => $intent->id],
                [
                    'clinic_id' => $clinic->id,
                    'local_payment_id' => (string) $data['local_payment_id'],
                    'local_payment_number' => (string) $data['local_payment_number'],
                    'acknowledged_at' => now(),
                    'acknowledgement_key' => (string) $data['acknowledgement_key'],
                    'response_metadata' => [],
                ],
            );
        }

        $intent->forceFill([
            'sync_status' => 'synced',
            'last_synced_at' => now(),
        ])->save();

        $this->recordSyncAttempt($intent, 'succeeded', (string) ($data['acknowledgement_key'] ?? Str::uuid()));

        $this->audit(
            clinicId: $clinic->id,
            actorType: $client ? 'service_client' : 'system',
            actorId: $client?->id,
            action: 'cloud_intent.acknowledged',
            entityType: 'cloud_payment_intents',
            entityId: $intent->id,
            metadata: [
                'order_id' => $intent->order_id,
                'local_payment_number' => $data['local_payment_number'] ?? null,
            ],
            ip: $ip,
        );

        return $intent->fresh();
    }

    private function mapMidtransStatus(string $transactionStatus, string $fraudStatus): string
    {
        return match ($transactionStatus) {
            'settlement' => 'paid',
            'capture' => $fraudStatus === 'deny' ? 'failed' : 'paid',
            'expire' => 'expired',
            'cancel' => 'cancelled',
            'deny', 'failure' => 'failed',
            default => 'pending',
        };
    }

    /** @param array<string, mixed> $metadata */
    private function audit(
        ?string $clinicId,
        string $actorType,
        ?string $actorId,
        string $action,
        string $entityType,
        string $entityId,
        array $metadata,
        ?string $ip,
    ): void {
        CloudAuditLog::query()->create([
            'clinic_id' => $clinicId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => $metadata,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
