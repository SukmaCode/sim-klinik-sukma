<?php

namespace App\Modules\Billing\Cloud\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Cloud\Models\CloudClinic;
use App\Modules\Billing\Cloud\Models\CloudHealthLog;
use App\Modules\Billing\Cloud\Models\CloudPaymentIntent;
use App\Modules\Billing\Cloud\Models\ServiceClient;
use App\Modules\Billing\Cloud\Services\CloudPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class CloudPaymentApiController extends Controller
{
    public function __construct(
        private readonly CloudPaymentService $cloudService,
    ) {}

    public function registerIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'local_invoice_id' => ['required', 'uuid'],
            'local_invoice_number' => ['required', 'string', 'max:60'],
            'order_id' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        /** @var CloudClinic $clinic */
        $clinic = $request->attributes->get('cloud_clinic');
        /** @var ServiceClient $client */
        $client = $request->attributes->get('cloud_client');

        $intent = $this->cloudService->registerIntent($clinic, $validated, $client, $request->ip());

        return response()->json([
            'data' => [
                'id' => $intent->id,
                'order_id' => $intent->order_id,
                'provider' => $intent->provider,
                'provider_transaction_id' => $intent->provider_transaction_id,
                'amount' => $intent->amount,
                'currency' => $intent->currency,
                'payment_status' => $intent->payment_status,
                'sync_status' => $intent->sync_status,
                'qr_payload' => $intent->qr_payload,
                'checkout_url' => $intent->checkout_url,
                'expires_at' => $intent->expires_at?->toIso8601String(),
                'provider_payment_reference' => $intent->provider_payment_reference,
            ],
        ], 201);
    }

    public function handleMidtransWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            $payload = $request->all();
            $rawBody = json_encode($payload) ?: '{}';
        }

        $result = $this->cloudService->handleMidtransWebhook($payload, $rawBody, $request->ip());

        return response()->json($result, $result['http_status']);
    }

    public function pendingSync(Request $request): JsonResponse
    {
        /** @var CloudClinic $clinic */
        $clinic = $request->attributes->get('cloud_clinic');
        $limit = min(max((int) $request->query('limit', 50), 1), 100);

        $intents = $this->cloudService->pendingSyncIntents($clinic, $limit)->map(fn (CloudPaymentIntent $intent): array => [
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
        ])->values();

        return response()->json(['data' => $intents]);
    }

    public function acknowledge(Request $request, string $cloudIntent): JsonResponse
    {
        $validated = $request->validate([
            'acknowledgement_key' => ['required', 'string', 'max:180'],
            'local_payment_id' => ['nullable', 'uuid'],
            'local_payment_number' => ['nullable', 'string', 'max:60'],
        ]);

        /** @var CloudClinic $clinic */
        $clinic = $request->attributes->get('cloud_clinic');
        /** @var ServiceClient $client */
        $client = $request->attributes->get('cloud_client');

        $intent = CloudPaymentIntent::query()->findOrFail($cloudIntent);
        $updated = $this->cloudService->acknowledgeSync($clinic, $intent, $validated, $client, $request->ip());

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'sync_status' => $updated->sync_status,
                'last_synced_at' => $updated->last_synced_at?->toIso8601String(),
            ],
        ]);
    }

    public function health(): JsonResponse
    {
        $start = hrtime(true);
        try {
            DB::connection('mysql_cloud')->select('SELECT 1');
            $elapsed = (int) round((hrtime(true) - $start) / 1_000_000);

            CloudHealthLog::query()->create([
                'component' => 'mysql_cloud',
                'status' => 'healthy',
                'response_time_ms' => $elapsed,
                'details' => ['message' => 'Koneksi database cloud pembayaran aktif.'],
                'checked_at' => now(),
            ]);

            return response()->json([
                'status' => 'healthy',
                'response_time_ms' => $elapsed,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ], 503);
        }
    }
}
