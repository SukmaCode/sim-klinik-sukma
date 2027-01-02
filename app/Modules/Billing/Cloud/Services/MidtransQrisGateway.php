<?php

namespace App\Modules\Billing\Cloud\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MidtransQrisGateway
{
    public function isProduction(): bool
    {
        return (bool) config('services.midtrans.is_production', false);
    }

    public function isSandboxSimulator(): bool
    {
        return ! $this->isProduction() && trim((string) config('services.midtrans.server_key', '')) === '';
    }

    public function effectiveServerKey(): string
    {
        $configured = trim((string) config('services.midtrans.server_key', ''));
        if ($configured !== '') {
            return $configured;
        }

        if (! $this->isProduction()) {
            return (string) config('services.midtrans.sandbox_signing_key', 'SB-Mid-server-local-sandbox-sim');
        }

        return '';
    }

    public function computeSignature(string $orderId, string $statusCode, string $grossAmount, ?string $serverKey = null): string
    {
        $key = $serverKey ?? $this->effectiveServerKey();

        return hash('sha512', $orderId.$statusCode.$grossAmount.$key);
    }

    /** @param array<string, mixed> $payload */
    public function verifySignature(array $payload): bool
    {
        $serverKey = $this->effectiveServerKey();
        if ($serverKey === '') {
            return false;
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $provided = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $provided === '') {
            return false;
        }

        $expected = $this->computeSignature($orderId, $statusCode, $grossAmount, $serverKey);

        return hash_equals($expected, strtolower($provided));
    }

    /**
     * @return array{
     *     provider_transaction_id: ?string,
     *     checkout_url: ?string,
     *     qr_payload: string,
     *     expires_at: \Illuminate\Support\Carbon,
     *     provider_reference: array<string, mixed>
     * }
     */
    public function createQrisCharge(string $orderId, float $amount, ?string $clinicName = null): array
    {
        if (! $this->isSandboxSimulator()) {
            $serverKey = $this->effectiveServerKey();
            if ($serverKey === '') {
                throw new RuntimeException('MIDTRANS_SERVER_KEY wajib diisi pada mode produksi.');
            }

            $baseUrl = $this->isProduction()
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com';

            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(12)
                ->post($baseUrl.'/v2/charge', [
                    'payment_type' => 'qris',
                    'transaction_details' => [
                        'order_id' => $orderId,
                        'gross_amount' => (int) round($amount),
                    ],
                    'qris' => [
                        'acquirer' => 'gopay',
                    ],
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Gagal membuat transaksi QRIS di Midtrans (HTTP '.$response->status().').');
            }

            $body = $response->json();
            if (! is_array($body)) {
                throw new RuntimeException('Respons Midtrans tidak valid.');
            }

            $qrActionUrl = null;
            if (is_array($body['actions'] ?? null)) {
                foreach ($body['actions'] as $action) {
                    if (is_array($action) && ($action['name'] ?? '') === 'generate-qr-code' && ! empty($action['url'])) {
                        $qrActionUrl = (string) $action['url'];
                        break;
                    }
                }
            }

            $qrPayload = (string) ($body['qr_string'] ?? $qrActionUrl ?? '');
            if ($qrPayload === '') {
                throw new RuntimeException('Midtrans tidak mengembalikan data QRIS untuk transaksi ini.');
            }

            $expiresAt = ! empty($body['expiry_time'])
                ? now()->parse((string) $body['expiry_time'])
                : now()->addMinutes(15);

            return [
                'provider_transaction_id' => ! empty($body['transaction_id']) ? (string) $body['transaction_id'] : null,
                'checkout_url' => $qrActionUrl,
                'qr_payload' => $qrPayload,
                'expires_at' => $expiresAt,
                'provider_reference' => [
                    'mode' => $this->isProduction() ? 'midtrans_production' : 'midtrans_sandbox',
                    'acquirer' => (string) ($body['acquirer'] ?? 'qris'),
                    'status_code' => (string) ($body['status_code'] ?? ''),
                ],
            ];
        }

        // ponytail: Deterministic EMVCo-style payload for offline/sandbox simulator when MIDTRANS_SERVER_KEY is empty
        $merchantLabel = substr(preg_replace('/[^A-Z0-9 ]/', '', strtoupper($clinicName ?: 'SIM KLINIK')) ?: 'SIM KLINIK', 0, 25);
        $amountStr = (string) (int) round($amount);
        $checksum = strtoupper(substr(hash('sha256', $orderId.'|'.$amountStr), 0, 4));
        $qrPayload = sprintf(
            '00020101021226580014ID.CO.SANDBOX.QR01189360091430000000000215%s52048099530336054%02d%s5802ID59%02d%s6304%s',
            substr($orderId, 0, 15),
            strlen($amountStr),
            $amountStr,
            strlen($merchantLabel),
            $merchantLabel,
            $checksum,
        );

        return [
            'provider_transaction_id' => null,
            'checkout_url' => null,
            'qr_payload' => $qrPayload,
            'expires_at' => now()->addMinutes(15),
            'provider_reference' => [
                'mode' => 'sandbox_simulator',
                'acquirer' => 'gopay_qris',
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function buildSandboxWebhookPayload(
        string $orderId,
        float $amount,
        string $transactionStatus = 'settlement',
        ?string $transactionId = null,
    ): array {
        if ($this->isProduction()) {
            throw new RuntimeException('Simulasi webhook sandbox dilarang pada mode produksi.');
        }

        $statusCode = '200';
        $grossAmount = number_format($amount, 2, '.', '');
        $txnId = $transactionId ?: 'sb-'.Str::uuid();

        return [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'currency' => 'IDR',
            'transaction_id' => $txnId,
            'transaction_status' => $transactionStatus,
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
            'settlement_time' => now()->toDateTimeString(),
            'signature_key' => $this->computeSignature($orderId, $statusCode, $grossAmount),
        ];
    }
}
