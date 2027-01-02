<?php

namespace App\Modules\Integration\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Integration\Models\IntegrationConfig;
use App\Modules\Integration\Models\IntegrationLog;
use App\Modules\Integration\Models\OutboxEvent;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegrationAndOutboxFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $techSupport;

    private User $admin;

    private User $doctor;

    private User $cashier;

    private QueueType $poliUmum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $this->owner = $this->createUserWithRole('owner', 'owner_int');
        $this->techSupport = $this->createUserWithRole('technical_support', 'tech_int');
        $this->admin = $this->createUserWithRole('administrasi', 'admin_int');
        $this->doctor = $this->createUserWithRole('dokter', 'dokter_int');
        $this->cashier = $this->createUserWithRole('kasir', 'kasir_int');

        Practitioner::query()->create([
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->doctor->id,
            'practitioner_type' => 'doctor',
            'license_number' => 'SIP-INT-001',
            'specialty' => 'Dokter Umum',
            'is_active' => true,
        ]);

        $this->poliUmum = QueueType::query()->where('clinic_id', $this->clinic->id)->firstOrFail();
    }

    public function test_rbac_and_encrypted_config_management(): void
    {
        $this->actingAs($this->cashier)->get('/integrations')->assertStatus(403);
        $this->actingAs($this->doctor)->get('/integrations')->assertStatus(403);

        $this->actingAs($this->techSupport)
            ->get('/integrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Integration::IntegrationsIndex', false));

        // Save BPJS PCare config with secrets
        $this->actingAs($this->owner)
            ->put('/integrations/bpjs_pcare', [
                'environment' => 'sandbox',
                'is_enabled' => true,
                'sandbox_simulator' => true,
                'base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev',
                'ppk_code' => '0123B001',
                'kd_aplikasi' => '095',
                'cons_id' => '12345678',
                'secret_key' => 'SUPER-SECRET-KEY-999',
                'user_key' => 'USER-KEY-888',
            ])
            ->assertRedirect('/integrations');

        $config = IntegrationConfig::query()
            ->where('clinic_id', $this->clinic->id)
            ->where('provider', 'bpjs_pcare')
            ->firstOrFail();

        $this->assertNotNull($config->credential_ref);
        $this->assertStringNotContainsString('SUPER-SECRET-KEY-999', (string) $config->credential_ref);

        // Plaintext secret MUST NOT leak in activity_logs
        $auditDump = DB::table('activity_logs')->where('action', 'integration.config_updated')->value('new_values');
        $this->assertStringNotContainsString('SUPER-SECRET-KEY-999', (string) $auditDump);

        // Plaintext secret MUST NOT leak in Inertia response props
        $pageRes = $this->actingAs($this->owner)->get('/integrations')->assertOk();
        $this->assertStringNotContainsString('SUPER-SECRET-KEY-999', $pageRes->getContent());

        // Blank secret inputs must preserve existing encrypted credentials
        $oldCipher = $config->credential_ref;
        $this->actingAs($this->owner)
            ->put('/integrations/bpjs_pcare', [
                'environment' => 'sandbox',
                'is_enabled' => true,
                'sandbox_simulator' => true,
                'base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev',
                'ppk_code' => '0123B002',
                'kd_aplikasi' => '095',
                'secret_key' => '',
            ])
            ->assertRedirect('/integrations');

        $config->refresh();
        $this->assertNotNull($config->credential_ref);
        $this->assertNotSame($oldCipher, $config->credential_ref);
        $this->assertSame('0123B002', $config->settings['ppk_code']);

        // Connection test records integration_logs & updates last_verified_at
        $this->actingAs($this->owner)
            ->post("/integrations/{$config->id}/test")
            ->assertRedirect('/integrations');

        $this->assertNotNull($config->fresh()->last_verified_at);
        $this->assertDatabaseHas('integration_logs', [
            'clinic_id' => $this->clinic->id,
            'provider' => 'bpjs_pcare',
            'operation' => 'test_connection',
            'status' => 'succeeded',
        ]);
    }

    public function test_outbox_enqueue_on_visit_and_signed_rme_and_dispatch(): void
    {
        // Enable all 3 providers in sandbox simulator mode
        $this->actingAs($this->owner)->put('/integrations/bpjs_antrol', [
            'environment' => 'sandbox',
            'is_enabled' => true,
            'sandbox_simulator' => true,
            'base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanfktp_dev',
            'ppk_code' => '0123B001',
        ]);
        $this->actingAs($this->owner)->put('/integrations/bpjs_pcare', [
            'environment' => 'sandbox',
            'is_enabled' => true,
            'sandbox_simulator' => true,
            'base_url' => 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev',
            'ppk_code' => '0123B001',
        ]);
        $this->actingAs($this->owner)->put('/integrations/satusehat', [
            'environment' => 'sandbox',
            'is_enabled' => true,
            'sandbox_simulator' => true,
            'base_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',
            'auth_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1',
            'organization_id' => 'ORG-TEST-001',
            'location_id' => 'LOC-TEST-001',
        ]);

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202701-0881',
            'full_name' => 'Pasien BPJS Integrasi',
            'status' => 'active',
        ]);

        // Umum visit should NOT enqueue bpjs_antrol
        $this->actingAs($this->admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $this->poliUmum->id,
            'payment_guarantee' => 'Umum',
        ])->assertRedirect();
        $this->assertSame(0, OutboxEvent::query()->where('event_type', 'bpjs_antrol.queue_registered')->count());

        // BPJS visit MUST enqueue bpjs_antrol
        $this->actingAs($this->admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $this->poliUmum->id,
            'payment_guarantee' => 'BPJS Kesehatan',
        ])->assertRedirect();

        $bpjsVisit = Visit::query()->where('payment_guarantee', 'BPJS Kesehatan')->firstOrFail();
        $this->assertDatabaseHas('outbox_events', [
            'event_key' => "bpjs_antrol:visit:{$bpjsVisit->id}",
            'status' => 'pending',
        ]);

        // Create & sign doctor_note with ICD-10 diagnosis
        $this->actingAs($this->doctor)->post("/rme/visits/{$bpjsVisit->id}/records", [
            'record_type' => 'doctor_note',
            'subjective' => 'Demam 2 hari',
            'objective' => 'Suhu 38.2 C',
            'assessment' => 'ISPA akut',
            'plan' => 'Istirahat dan antipiretik',
            'diagnoses' => [
                ['diagnosis_code' => 'J06.9', 'diagnosis_name' => 'ISPA Akut', 'diagnosis_type' => 'primary'],
            ],
        ])->assertRedirect();

        $record = MedicalRecord::query()->where('visit_id', $bpjsVisit->id)->firstOrFail();
        $this->actingAs($this->doctor)->post("/rme/records/{$record->id}/sign")->assertRedirect();

        // Both SATUSEHAT FHIR Bundle & BPJS PCare outbox events must exist
        $satusehatEvent = OutboxEvent::query()->where('event_key', "satusehat:rme:{$record->id}")->firstOrFail();
        $this->assertSame('Bundle', $satusehatEvent->payload['resourceType'] ?? null);
        $this->assertSame('Encounter', $satusehatEvent->payload['entry'][0]['resource']['resourceType'] ?? null);
        $this->assertSame('Condition', $satusehatEvent->payload['entry'][1]['resource']['resourceType'] ?? null);

        $this->assertDatabaseHas('outbox_events', [
            'event_key' => "bpjs_pcare:rme:{$record->id}",
            'status' => 'pending',
        ]);

        // Dispatch all pending outbox events
        Artisan::call('integrations:dispatch-outbox');
        $this->assertSame(3, OutboxEvent::query()->where('status', 'published')->count());
        $this->assertSame(3, IntegrationLog::query()->where('status', 'succeeded')->count());

        // Idempotent re-dispatch does not create extra logs
        Artisan::call('integrations:dispatch-outbox');
        $this->assertSame(3, IntegrationLog::query()->where('status', 'succeeded')->count());
    }

    public function test_failed_dispatch_backs_off_and_supports_manual_retry(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'upstream down'], 503),
        ]);

        $this->actingAs($this->owner)->put('/integrations/bpjs_antrol', [
            'environment' => 'sandbox',
            'is_enabled' => true,
            'sandbox_simulator' => false,
            'base_url' => 'https://example-bpjs.test/antrean',
            'ppk_code' => '0123B001',
            'cons_id' => '99999',
            'secret_key' => 'secret-999',
            'user_key' => 'ukey-999',
        ]);

        $event = OutboxEvent::query()->create([
            'clinic_id' => $this->clinic->id,
            'event_key' => 'bpjs_antrol:test:retry-1',
            'aggregate_type' => 'visit',
            'aggregate_id' => (string) Str::uuid(),
            'event_type' => 'bpjs_antrol.queue_registered',
            'payload' => ['kode_poli' => 'UMU'],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);

        Artisan::call('integrations:dispatch-outbox');
        $event->refresh();
        $this->assertSame('failed', $event->status);
        $this->assertSame(1, $event->attempts);

        $this->actingAs($this->owner)
            ->post("/integrations/outbox/{$event->id}/retry")
            ->assertRedirect('/integrations?tab=outbox');

        $event->refresh();
        $this->assertSame('pending', $event->status);
        $this->assertNull($event->last_error);
    }

    private function createUserWithRole(string $roleSlug, string $username): User
    {
        $role = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', $roleSlug)->firstOrFail();

        $user = User::query()->create([
            'clinic_id' => $this->clinic->id,
            'name' => ucfirst($username),
            'username' => $username,
            'email' => "{$username}@klinik.local",
            'password' => 'password',
            'status' => 'active',
        ]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $this->clinic->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_at' => now(),
        ]);

        return $user;
    }
}
