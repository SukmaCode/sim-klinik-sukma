<?php

namespace App\Modules\Integration\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integration\Models\IntegrationConfig;
use App\Modules\Integration\Models\IntegrationLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class IntegrationConfigService
{
    public function __construct(
        private readonly BpjsFktpAdapter $bpjsAdapter,
        private readonly SatusehatFhirAdapter $satusehatAdapter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array<string, array{label: string, description: string, default_base_url: string, default_auth_url: string}> */
    public static function providerCatalog(): array
    {
        return [
            'bpjs_pcare' => [
                'label' => 'BPJS PCare FKTP',
                'description' => 'Pelaporan kunjungan, diagnosis ICD-10, dan rujukan peserta BPJS Klinik Pratama.',
                'default_base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev',
                'default_auth_url' => '',
            ],
            'bpjs_antrol' => [
                'label' => 'BPJS Antrean Online (Antrol) FKTP',
                'description' => 'Sinkronisasi antrean pendaftaran pasien BPJS secara otomatis melalui outbox.',
                'default_base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanfktp_dev',
                'default_auth_url' => '',
            ],
            'satusehat' => [
                'label' => 'SATUSEHAT FHIR R4',
                'description' => 'Pengiriman Encounter dan Condition (ICD-10) dari RME yang sudah disahkan dokter.',
                'default_base_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',
                'default_auth_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listForClinic(string $clinicId): array
    {
        $configs = IntegrationConfig::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('updated_at')
            ->get()
            ->groupBy('provider');

        $rows = [];
        foreach (self::providerCatalog() as $provider => $meta) {
            /** @var IntegrationConfig|null $config */
            $config = $configs->get($provider)?->first();
            $creds = $config ? $this->decryptCredentials($config) : [];
            $hintSource = (string) ($creds['cons_id'] ?? $creds['client_id'] ?? '');
            $hint = $hintSource !== '' ? str_repeat('*', max(0, strlen($hintSource) - 4)).substr($hintSource, -4) : null;

            $rows[] = [
                'id' => $config?->id,
                'provider' => $provider,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'environment' => $config?->environment ?? 'sandbox',
                'is_enabled' => (bool) ($config?->is_enabled ?? false),
                'has_credentials' => count(array_filter($creds, fn ($v) => is_string($v) && $v !== '')) > 0,
                'credential_hint' => $hint,
                'last_verified_at' => $config?->last_verified_at?->toIso8601String(),
                'settings' => [
                    'base_url' => (string) ($config?->settings['base_url'] ?? $meta['default_base_url']),
                    'auth_url' => (string) ($config?->settings['auth_url'] ?? $meta['default_auth_url']),
                    'ppk_code' => (string) ($config?->settings['ppk_code'] ?? ''),
                    'kd_aplikasi' => (string) ($config?->settings['kd_aplikasi'] ?? '095'),
                    'organization_id' => (string) ($config?->settings['organization_id'] ?? ''),
                    'location_id' => (string) ($config?->settings['location_id'] ?? ''),
                    'sandbox_simulator' => (bool) ($config?->settings['sandbox_simulator'] ?? true),
                ],
            ];
        }

        return $rows;
    }

    /** @param array<string, mixed> $data */
    public function upsertConfig(User $actor, string $provider, array $data, ?Request $request = null): IntegrationConfig
    {
        if (! array_key_exists($provider, self::providerCatalog())) {
            throw ValidationException::withMessages(['provider' => 'Provider integrasi tidak dikenali.']);
        }

        $environment = (string) ($data['environment'] ?? 'sandbox');
        $config = IntegrationConfig::query()
            ->where('clinic_id', $actor->clinic_id)
            ->where('provider', $provider)
            ->where('environment', $environment)
            ->first();

        $existingCreds = $config ? $this->decryptCredentials($config) : [];
        $secretFields = ['cons_id', 'secret_key', 'user_key', 'username', 'password', 'client_id', 'client_secret'];
        $mergedCreds = $existingCreds;

        foreach ($secretFields as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field]) && trim($data[$field]) !== '') {
                $mergedCreds[$field] = trim($data[$field]);
            }
        }

        $encryptedRef = count($mergedCreds) > 0
            ? Crypt::encryptString(json_encode($mergedCreds) ?: '{}')
            : null;

        $settings = [
            'base_url' => trim((string) ($data['base_url'] ?? '')),
            'auth_url' => trim((string) ($data['auth_url'] ?? '')),
            'ppk_code' => trim((string) ($data['ppk_code'] ?? '')),
            'kd_aplikasi' => trim((string) ($data['kd_aplikasi'] ?? '095')) ?: '095',
            'organization_id' => trim((string) ($data['organization_id'] ?? '')),
            'location_id' => trim((string) ($data['location_id'] ?? '')),
            'sandbox_simulator' => (bool) ($data['sandbox_simulator'] ?? true),
        ];

        $saved = IntegrationConfig::query()->updateOrCreate(
            [
                'clinic_id' => $actor->clinic_id,
                'provider' => $provider,
                'environment' => $environment,
            ],
            [
                'is_enabled' => (bool) ($data['is_enabled'] ?? false),
                'credential_ref' => $encryptedRef,
                'settings' => $settings,
            ],
        );

        // Zero credentials ever logged in activity_logs
        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'integration',
            action: 'integration.config_updated',
            recordType: 'integration_configs',
            recordId: $saved->id,
            newValues: [
                'provider' => $provider,
                'environment' => $environment,
                'is_enabled' => $saved->is_enabled,
                'sandbox_simulator' => $settings['sandbox_simulator'],
                'has_credentials' => $encryptedRef !== null,
            ],
            request: $request,
        );

        return $saved;
    }

    /** @return array<string, mixed> */
    public function decryptCredentials(IntegrationConfig $config): array
    {
        if (empty($config->credential_ref)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($config->credential_ref), true);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function activeConfig(string $clinicId, string $provider): ?IntegrationConfig
    {
        return IntegrationConfig::query()
            ->where('clinic_id', $clinicId)
            ->where('provider', $provider)
            ->where('is_enabled', true)
            ->orderByRaw("CASE WHEN environment = 'production' THEN 0 ELSE 1 END")
            ->first();
    }

    public function testConnection(User $actor, IntegrationConfig $config, ?Request $request = null): IntegrationLog
    {
        if ($config->clinic_id !== $actor->clinic_id) {
            abort(403, 'Konfigurasi integrasi berada di luar cakupan klinik Anda.');
        }

        $log = IntegrationLog::query()->create([
            'clinic_id' => $actor->clinic_id,
            'provider' => $config->provider,
            'direction' => 'outbound',
            'operation' => 'test_connection',
            'status' => 'started',
            'request_id' => (string) Str::uuid(),
            'request_metadata' => ['environment' => $config->environment],
            'response_metadata' => [],
            'started_at' => now(),
        ]);

        try {
            $credentials = $this->decryptCredentials($config);
            $result = $config->provider === 'satusehat'
                ? $this->satusehatAdapter->testConnection($config, $credentials)
                : $this->bpjsAdapter->testConnection($config, $credentials);

            $log->forceFill([
                'status' => $result['ok'] ? 'succeeded' : 'failed',
                'response_code' => $result['response_code'],
                'error_message' => $result['ok'] ? null : $result['message'],
                'response_metadata' => [...$result['metadata'], 'message' => $result['message']],
                'finished_at' => now(),
            ])->save();

            if ($result['ok']) {
                $config->forceFill(['last_verified_at' => now()])->save();
            }
        } catch (Throwable $e) {
            $log->forceFill([
                'status' => 'failed',
                'response_code' => 'EXCEPTION',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ])->save();
        }

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'integration',
            action: 'integration.connection_tested',
            recordType: 'integration_configs',
            recordId: $config->id,
            newValues: [
                'provider' => $config->provider,
                'status' => $log->status,
                'response_code' => $log->response_code,
            ],
            request: $request,
        );

        return $log;
    }
}
