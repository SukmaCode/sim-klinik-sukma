<?php

namespace App\Modules\Billing\Services;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Cloud\Models\CloudClinic;
use App\Modules\Billing\Cloud\Services\CloudPaymentService;
use App\Modules\Billing\Cloud\Services\MidtransQrisGateway;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentIntent;
use App\Modules\Billing\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class QrisPaymentService
{
    public function __construct(
        private readonly CloudPaymentService $cloudService,
        private readonly MidtransQrisGateway $gateway,
        private readonly CloudPaymentSyncService $syncService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createIntent(User $actor, Invoice $invoice, float $amount, ?Request $request = null): PaymentIntent
    {
        if ($invoice->clinic_id !== $actor->clinic_id) {
            abort(403, 'Invoice berada di luar cakupan klinik Anda.');
        }

        $roundedAmount = round($amount, 0);
        if ($roundedAmount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal QRIS harus lebih dari Rp 0.']);
        }

        if (in_array($invoice->status, ['void', 'cancelled', 'paid'], true)) {
            throw ValidationException::withMessages([
                'qris' => 'Invoice ini sudah lunas atau dibatalkan sehingga tidak dapat membuat tagihan QRIS baru.',
            ]);
        }

        if ($roundedAmount > $invoice->balance_due) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal QRIS tidak boleh melebihi sisa tagihan (Rp '.number_format($invoice->balance_due, 0, ',', '.').').',
            ]);
        }

        $openShift = CashierShift::query()
            ->where('clinic_id', $actor->clinic_id)
            ->where('cashier_user_id', $actor->id)
            ->where('status', 'open')
            ->first();

        if (! $openShift) {
            throw ValidationException::withMessages([
                'shift' => 'Kasir wajib membuka sesi kasir terlebih dahulu sebelum membuat pembayaran QRIS.',
            ]);
        }

        $qrisMethod = PaymentMethod::query()
            ->where('clinic_id', $actor->clinic_id)
            ->where('code', 'QRIS')
            ->where('is_active', true)
            ->first();

        if (! $qrisMethod) {
            throw ValidationException::withMessages([
                'qris' => 'Metode pembayaran QRIS belum diaktifkan di Pengaturan Klinik.',
            ]);
        }

        $orderId = 'QRIS-'.$invoice->invoice_number.'-'.strtoupper(Str::random(6));
        $clinic = Clinic::query()->findOrFail($actor->clinic_id);

        // Zero patient PII or medical records sent to Cloud Payment Service
        $cloudPayload = [
            'local_invoice_id' => $invoice->id,
            'local_invoice_number' => $invoice->invoice_number,
            'order_id' => $orderId,
            'amount' => $roundedAmount,
            'currency' => 'IDR',
        ];

        $cloudData = $this->registerWithCloud($clinic, $cloudPayload);

        $intent = PaymentIntent::query()->create([
            'clinic_id' => $actor->clinic_id,
            'invoice_id' => $invoice->id,
            'cloud_payment_intent_id' => $cloudData['id'],
            'provider' => 'midtrans',
            'order_id' => $orderId,
            'amount' => $roundedAmount,
            'currency' => 'IDR',
            'provider_transaction_id' => ! empty($cloudData['provider_transaction_id']) ? (string) $cloudData['provider_transaction_id'] : null,
            'payment_status' => 'pending',
            'sync_status' => 'pending',
            'expires_at' => $cloudData['expires_at'] ? now()->parse((string) $cloudData['expires_at']) : now()->addMinutes(15),
            'provider_reference' => [
                'qr_payload' => $cloudData['qr_payload'] ?? null,
                'checkout_url' => $cloudData['checkout_url'] ?? null,
                'mode' => $cloudData['provider_payment_reference']['mode'] ?? 'sandbox_simulator',
                'cashier_shift_id' => $openShift->id,
                'created_by' => $actor->id,
            ],
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'billing',
            action: 'payment_intent.created',
            recordType: 'payment_intents',
            recordId: $intent->id,
            newValues: [
                'order_id' => $intent->order_id,
                'cloud_payment_intent_id' => $intent->cloud_payment_intent_id,
                'invoice_number' => $invoice->invoice_number,
                'amount' => $roundedAmount,
            ],
            request: $request,
        );

        return $intent;
    }

    /** @return array{webhook: array<string, mixed>, sync: array<string, int>} */
    public function simulateSandboxPaid(User $actor, PaymentIntent $intent, ?Request $request = null): array
    {
        if ($this->gateway->isProduction()) {
            abort(403, 'Simulasi pembayaran sandbox tidak tersedia pada mode produksi.');
        }

        if ($intent->clinic_id !== $actor->clinic_id) {
            abort(403, 'Intent pembayaran berada di luar cakupan klinik Anda.');
        }

        $payload = $this->gateway->buildSandboxWebhookPayload($intent->order_id, (float) $intent->amount, 'settlement');
        $rawBody = json_encode($payload) ?: '{}';

        $webhookResult = $this->cloudService->handleMidtransWebhook($payload, $rawBody, $request?->ip());
        $syncSummary = $this->syncService->syncClinic($actor->clinic_id, $actor);

        return [
            'webhook' => $webhookResult,
            'sync' => $syncSummary,
        ];
    }

    /**
     * @param  array{local_invoice_id: string, local_invoice_number: string, order_id: string, amount: float, currency: string}  $payload
     * @return array<string, mixed>
     */
    private function registerWithCloud(Clinic $clinic, array $payload): array
    {
        $mode = (string) config('services.cloud_payment.mode', 'in_process');
        $baseUrl = rtrim((string) config('services.cloud_payment.base_url', ''), '/');

        if ($mode === 'http' && $baseUrl !== '') {
            $response = Http::withHeaders([
                'X-Clinic-Client-Key' => (string) config('services.cloud_payment.api_key', ''),
            ])->acceptJson()->timeout(10)->post($baseUrl.'/api/cloud/v1/payment-intents', $payload);

            if (! $response->successful()) {
                throw new RuntimeException('Layanan Cloud Payment tidak dapat dijangkau (HTTP '.$response->status().').');
            }

            return (array) $response->json('data', []);
        }

        // ponytail: In-process call shares mysql_cloud directly in single-host dev/sandbox
        $cloudClinic = CloudClinic::query()->firstOrCreate(
            ['clinic_code' => $clinic->clinic_code],
            [
                'display_name' => $clinic->name,
                'merchant_reference' => 'SIM-KLINIK-SANDBOX',
                'is_active' => true,
            ],
        );

        $cloudIntent = $this->cloudService->registerIntent($cloudClinic, $payload);

        return [
            'id' => $cloudIntent->id,
            'provider_transaction_id' => $cloudIntent->provider_transaction_id,
            'qr_payload' => $cloudIntent->qr_payload,
            'checkout_url' => $cloudIntent->checkout_url,
            'expires_at' => $cloudIntent->expires_at?->toIso8601String(),
            'provider_payment_reference' => $cloudIntent->provider_payment_reference,
        ];
    }
}
