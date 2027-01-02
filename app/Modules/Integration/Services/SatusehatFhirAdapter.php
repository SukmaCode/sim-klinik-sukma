<?php

namespace App\Modules\Integration\Services;

use App\Modules\Integration\Models\IntegrationConfig;
use App\Modules\Integration\Models\OutboxEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SatusehatFhirAdapter
{
    /** @param array<string, mixed> $credentials */
    public function isSandboxSimulator(IntegrationConfig $config, array $credentials): bool
    {
        return (bool) ($config->settings['sandbox_simulator'] ?? true)
            || ($config->environment === 'sandbox' && empty($credentials['client_id']));
    }

    /**
     * Builds a minimal valid FHIR R4 transaction Bundle without raw NIK PII.
     *
     * @param  array<string, mixed>  $visit
     * @param  array<string, mixed>  $record
     * @param  list<array<string, mixed>>  $diagnoses
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function buildEncounterBundle(array $visit, array $record, array $diagnoses, array $settings): array
    {
        $orgId = (string) ($settings['organization_id'] ?? 'ORG-UNSET');
        $locationId = (string) ($settings['location_id'] ?? 'LOC-UNSET');
        $encounterRef = 'urn:uuid:'.$visit['id'];

        $entries = [
            [
                'fullUrl' => $encounterRef,
                'resource' => [
                    'resourceType' => 'Encounter',
                    'status' => 'finished',
                    'class' => [
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                        'code' => 'AMB',
                        'display' => 'ambulatory',
                    ],
                    'identifier' => [
                        [
                            'system' => "http://sys-ids.kemkes.go.id/encounter/{$orgId}",
                            'value' => (string) $visit['visit_number'],
                        ],
                    ],
                    'subject' => [
                        'reference' => 'Patient/'.$visit['patient_number'],
                        'display' => (string) $visit['patient_name'],
                    ],
                    'serviceProvider' => [
                        'reference' => "Organization/{$orgId}",
                    ],
                    'location' => [
                        [
                            'location' => [
                                'reference' => "Location/{$locationId}",
                            ],
                        ],
                    ],
                    'period' => [
                        'start' => (string) $visit['registered_at'],
                        'end' => (string) ($record['signed_at'] ?? now()->toIso8601String()),
                    ],
                ],
                'request' => [
                    'method' => 'POST',
                    'url' => 'Encounter',
                ],
            ],
        ];

        foreach ($diagnoses as $diagnosis) {
            if (empty($diagnosis['diagnosis_code'])) {
                continue;
            }

            $entries[] = [
                'fullUrl' => 'urn:uuid:'.($diagnosis['id'] ?? (string) Str::uuid()),
                'resource' => [
                    'resourceType' => 'Condition',
                    'clinicalStatus' => [
                        'coding' => [[
                            'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                            'code' => 'active',
                        ]],
                    ],
                    'code' => [
                        'coding' => [[
                            'system' => 'http://hl7.org/fhir/sid/icd-10',
                            'code' => (string) $diagnosis['diagnosis_code'],
                            'display' => (string) ($diagnosis['diagnosis_name'] ?? $diagnosis['diagnosis_code']),
                        ]],
                    ],
                    'subject' => [
                        'reference' => 'Patient/'.$visit['patient_number'],
                    ],
                    'encounter' => [
                        'reference' => $encounterRef,
                    ],
                ],
                'request' => [
                    'method' => 'POST',
                    'url' => 'Condition',
                ],
            ];
        }

        return [
            'resourceType' => 'Bundle',
            'type' => 'transaction',
            'entry' => $entries,
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{ok: bool, response_code: string, message: string, metadata: array<string, mixed>}
     */
    public function testConnection(IntegrationConfig $config, array $credentials): array
    {
        $settings = $config->settings ?? [];
        $orgId = trim((string) ($settings['organization_id'] ?? ''));

        if ($orgId === '') {
            return [
                'ok' => false,
                'response_code' => 'CONFIG_INCOMPLETE',
                'message' => 'Organization ID SATUSEHAT wajib diisi sebelum menguji koneksi.',
                'metadata' => ['provider' => 'satusehat'],
            ];
        }

        if ($this->isSandboxSimulator($config, $credentials)) {
            return [
                'ok' => true,
                'response_code' => '200',
                'message' => 'Simulasi koneksi SATUSEHAT FHIR R4 berhasil (mode sandbox simulator).',
                'metadata' => [
                    'mode' => 'sandbox_simulator',
                    'organization_id' => $orgId,
                ],
            ];
        }

        $token = $this->fetchAccessToken($config, $credentials);
        if (! $token) {
            return [
                'ok' => false,
                'response_code' => 'AUTH_FAILED',
                'message' => 'Gagal memperoleh token OAuth2 SATUSEHAT. Periksa Client ID, Client Secret, dan Auth URL.',
                'metadata' => ['provider' => 'satusehat'],
            ];
        }

        $baseUrl = rtrim((string) ($settings['base_url'] ?? ''), '/');
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get("{$baseUrl}/Organization/{$orgId}");

        return [
            'ok' => $response->successful(),
            'response_code' => (string) $response->status(),
            'message' => $response->successful()
                ? 'Koneksi live SATUSEHAT FHIR R4 berhasil diverifikasi.'
                : 'Endpoint SATUSEHAT mengembalikan status HTTP '.$response->status().'.',
            'metadata' => [
                'mode' => $config->environment,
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
        $payload = $event->payload ?? [];

        if ($this->isSandboxSimulator($config, $credentials)) {
            $validBundle = ($payload['resourceType'] ?? '') === 'Bundle' && is_array($payload['entry'] ?? null) && count($payload['entry']) > 0;
            if (! $validBundle) {
                return [
                    'ok' => false,
                    'response_code' => 'INVALID_BUNDLE',
                    'external_reference' => null,
                    'message' => 'Payload bukan FHIR R4 Bundle yang valid.',
                    'response_metadata' => ['mode' => 'sandbox_simulator'],
                ];
            }

            return [
                'ok' => true,
                'response_code' => '201',
                'external_reference' => 'FHIR-SB-'.Str::uuid(),
                'message' => 'FHIR R4 Bundle berhasil dikirim (mode sandbox simulator).',
                'response_metadata' => [
                    'mode' => 'sandbox_simulator',
                    'entries' => count($payload['entry']),
                ],
            ];
        }

        $token = $this->fetchAccessToken($config, $credentials);
        if (! $token) {
            return [
                'ok' => false,
                'response_code' => 'AUTH_FAILED',
                'external_reference' => null,
                'message' => 'Gagal memperoleh token OAuth2 SATUSEHAT.',
                'response_metadata' => ['provider' => 'satusehat'],
            ];
        }

        $baseUrl = rtrim((string) ($config->settings['base_url'] ?? ''), '/');
        $response = Http::withToken($token)->acceptJson()->timeout(15)->post($baseUrl, $payload);

        return [
            'ok' => $response->successful(),
            'response_code' => (string) $response->status(),
            'external_reference' => $response->json('entry.0.response.location') ?: $response->json('id'),
            'message' => $response->successful()
                ? 'FHIR R4 Bundle berhasil dikirim ke SATUSEHAT.'
                : 'SATUSEHAT menolak Bundle (HTTP '.$response->status().').',
            'response_metadata' => [
                'mode' => $config->environment,
                'http_status' => $response->status(),
            ],
        ];
    }

    /** @param array<string, mixed> $credentials */
    private function fetchAccessToken(IntegrationConfig $config, array $credentials): ?string
    {
        $clientId = trim((string) ($credentials['client_id'] ?? ''));
        $clientSecret = trim((string) ($credentials['client_secret'] ?? ''));
        $authUrl = rtrim((string) ($config->settings['auth_url'] ?? ''), '/');

        if ($clientId === '' || $clientSecret === '' || $authUrl === '') {
            return null;
        }

        $cacheKey = 'satusehat_token_'.hash('sha256', $config->id.'|'.$clientId);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($authUrl, $clientId, $clientSecret): ?string {
            $response = Http::asForm()->timeout(10)->post($authUrl.'/accesstoken?grant_type=client_credentials', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]);

            if (! $response->successful()) {
                return null;
            }

            $token = $response->json('access_token');

            return is_string($token) && $token !== '' ? $token : null;
        });
    }
}
