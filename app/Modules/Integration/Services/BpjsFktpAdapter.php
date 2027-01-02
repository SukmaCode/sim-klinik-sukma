<?php

namespace App\Modules\Integration\Services;

use App\Modules\Integration\Models\IntegrationConfig;
use App\Modules\Integration\Models\OutboxEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BpjsFktpAdapter
{
    /**
     * Builds official BPJS FKTP HMAC-SHA256 headers.
     *
     * @param  array<string, mixed>  $credentials
     * @return array<string, string>
     */
    public function buildSignatureHeaders(array $credentials, string $provider, ?int $timestamp = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $consId = (string) ($credentials['cons_id'] ?? '');
        $secretKey = (string) ($credentials['secret_key'] ?? '');
        $userKey = (string) ($credentials['user_key'] ?? '');
        $signature = base64_encode(hash_hmac('sha256', "{$consId}&{$ts}", $secretKey, true));

        $headers = [
            'X-cons-id' => $consId,
            'X-timestamp' => $ts,
            'X-signature' => $signature,
            'user_key' => $userKey,
        ];

        if ($provider === 'bpjs_pcare' && ! empty($credentials['username']) && ! empty($credentials['password'])) {
            $kdAplikasi = (string) ($credentials['kd_aplikasi'] ?? '095');
            $headers['X-Authorization'] = 'Basic '.base64_encode(
                "{$credentials['username']}:{$credentials['password']}:{$kdAplikasi}"
            );
        }

        return $headers;
    }

    /** @param array<string, mixed> $credentials */
    public function isSandboxSimulator(IntegrationConfig $config, array $credentials): bool
    {
        return (bool) ($config->settings['sandbox_simulator'] ?? true)
            || ($config->environment === 'sandbox' && empty($credentials['cons_id']));
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{ok: bool, response_code: string, message: string, metadata: array<string, mixed>}
     */
    public function testConnection(IntegrationConfig $config, array $credentials): array
    {
        $settings = $config->settings ?? [];
        $baseUrl = rtrim((string) ($settings['base_url'] ?? ''), '/');
        $ppkCode = trim((string) ($settings['ppk_code'] ?? ''));

        if ($baseUrl === '' || $ppkCode === '') {
            return [
                'ok' => false,
                'response_code' => 'CONFIG_INCOMPLETE',
                'message' => 'Base URL dan Kode PPK BPJS wajib diisi sebelum menguji koneksi.',
                'metadata' => ['provider' => $config->provider],
            ];
        }

        if ($this->isSandboxSimulator($config, $credentials)) {
            $simCreds = [
                'cons_id' => $credentials['cons_id'] ?? 'SANDBOX-CONS',
                'secret_key' => $credentials['secret_key'] ?? 'sandbox-secret-key',
                'user_key' => $credentials['user_key'] ?? 'sandbox-user-key',
                'username' => $credentials['username'] ?? 'sandbox_user',
                'password' => $credentials['password'] ?? 'sandbox_pass',
                'kd_aplikasi' => (string) ($settings['kd_aplikasi'] ?? '095'),
            ];
            $headers = $this->buildSignatureHeaders($simCreds, $config->provider);

            return [
                'ok' => true,
                'response_code' => '200',
                'message' => 'Simulasi koneksi BPJS FKTP berhasil (mode sandbox simulator).',
                'metadata' => [
                    'mode' => 'sandbox_simulator',
                    'provider' => $config->provider,
                    'ppk_code' => $ppkCode,
                    'signature_generated' => isset($headers['X-signature']) && $headers['X-signature'] !== '',
                ],
            ];
        }

        if (empty($credentials['cons_id']) || empty($credentials['secret_key']) || empty($credentials['user_key'])) {
            return [
                'ok' => false,
                'response_code' => 'CREDENTIALS_MISSING',
                'message' => 'Cons ID, Secret Key, dan User Key wajib diisi untuk koneksi live BPJS.',
                'metadata' => ['provider' => $config->provider],
            ];
        }

        $headers = $this->buildSignatureHeaders([
            ...$credentials,
            'kd_aplikasi' => (string) ($settings['kd_aplikasi'] ?? '095'),
        ], $config->provider);

        $endpoint = $config->provider === 'bpjs_antrol'
            ? $baseUrl.'/ref/poli/tanggal/'.now()->toDateString()
            : $baseUrl.'/poli/fktp/0/1';

        $response = Http::withHeaders($headers)->acceptJson()->timeout(10)->get($endpoint);

        return [
            'ok' => $response->successful(),
            'response_code' => (string) $response->status(),
            'message' => $response->successful()
                ? 'Koneksi live BPJS FKTP berhasil diverifikasi.'
                : 'Endpoint BPJS FKTP mengembalikan status HTTP '.$response->status().'.',
            'metadata' => [
                'mode' => $config->environment,
                'provider' => $config->provider,
                'http_status' => $response->status(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{ok: bool, response_code: string, external_reference: ?string, message: string, response_metadata: array<string, mixed>}
     */
    public function dispatchEvent(IntegrationConfig $config, array $credentials, OutboxEvent $event): array
    {
        $settings = $config->settings ?? [];
        $baseUrl = rtrim((string) ($settings['base_url'] ?? ''), '/');

        if ($this->isSandboxSimulator($config, $credentials)) {
            $simCreds = [
                'cons_id' => $credentials['cons_id'] ?? 'SANDBOX-CONS',
                'secret_key' => $credentials['secret_key'] ?? 'sandbox-secret-key',
                'user_key' => $credentials['user_key'] ?? 'sandbox-user-key',
                'kd_aplikasi' => (string) ($settings['kd_aplikasi'] ?? '095'),
            ];
            $this->buildSignatureHeaders($simCreds, $config->provider);

            return [
                'ok' => true,
                'response_code' => '200',
                'external_reference' => strtoupper($config->provider).'-SB-'.strtoupper(Str::random(8)),
                'message' => 'Event berhasil dikirim (mode sandbox simulator).',
                'response_metadata' => [
                    'mode' => 'sandbox_simulator',
                    'event_type' => $event->event_type,
                ],
            ];
        }

        if ($baseUrl === '' || empty($credentials['cons_id']) || empty($credentials['secret_key']) || empty($credentials['user_key'])) {
            return [
                'ok' => false,
                'response_code' => 'CONFIG_INCOMPLETE',
                'external_reference' => null,
                'message' => 'Konfigurasi atau kredensial live BPJS belum lengkap.',
                'response_metadata' => ['event_type' => $event->event_type],
            ];
        }

        $headers = $this->buildSignatureHeaders([
            ...$credentials,
            'kd_aplikasi' => (string) ($settings['kd_aplikasi'] ?? '095'),
        ], $config->provider);

        $endpoint = $config->provider === 'bpjs_antrol'
            ? $baseUrl.'/antrean/add'
            : $baseUrl.'/kunjungan';

        $response = Http::withHeaders($headers)->acceptJson()->timeout(12)->post($endpoint, $event->payload);

        return [
            'ok' => $response->successful(),
            'response_code' => (string) $response->status(),
            'external_reference' => $response->json('response.noKunjungan') ?: $response->json('response.kodebooking'),
            'message' => $response->successful()
                ? 'Event berhasil dikirim ke server BPJS FKTP.'
                : 'Gagal mengirim ke BPJS FKTP (HTTP '.$response->status().').',
            'response_metadata' => [
                'mode' => $config->environment,
                'http_status' => $response->status(),
            ],
        ];
    }
}
