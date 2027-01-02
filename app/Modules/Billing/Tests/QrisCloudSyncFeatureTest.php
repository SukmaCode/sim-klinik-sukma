<?php

namespace App\Modules\Billing\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Cloud\Models\CloudPaymentIntent;
use App\Modules\Billing\Cloud\Models\SyncAcknowledgement;
use App\Modules\Billing\Cloud\Models\WebhookEvent;
use App\Modules\Billing\Cloud\Services\MidtransQrisGateway;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentIntent;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Patient\Models\Patient;
use Database\Seeders\CloudPaymentSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QrisCloudSyncFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $cashier;

    private Invoice $invoice;

    private MidtransQrisGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        // Clean isolated cloud test database (sim_klinik_cloud_test)
        $cloud = DB::connection('mysql_cloud');
        $cloud->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
            'cloud_health_logs',
            'cloud_audit_logs',
            'sync_acknowledgements',
            'payment_sync_attempts',
            'webhook_events',
            'cloud_payment_intents',
            'service_clients',
            'cloud_clinics',
        ] as $table) {
            $cloud->table($table)->truncate();
        }
        $cloud->statement('SET FOREIGN_KEY_CHECKS=1');

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, CloudPaymentSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->owner = $this->createUserWithRole('owner', 'owner_qris');
        $this->cashier = $this->createUserWithRole('kasir', 'kasir_qris');
        $this->gateway = app(MidtransQrisGateway::class);

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202701-0901',
            'full_name' => 'Pasien QRIS Rahasia',
            'nik' => '3201010101010009',
            'status' => 'active',
        ]);

        $this->invoice = Invoice::query()->create([
            'clinic_id' => $this->clinic->id,
            'invoice_number' => 'INV-202701-0901',
            'patient_id' => $patient->id,
            'status' => 'open',
            'currency' => 'IDR',
            'subtotal' => 75000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'rounding_amount' => 0,
            'total_amount' => 75000,
            'amount_paid' => 0,
            'balance_due' => 75000,
            'issued_at' => now(),
            'created_by' => $this->cashier->id,
        ]);
    }

    public function test_qris_intent_webhook_idempotency_out_of_order_and_sync_recovery(): void
    {
        // Mandatory open cashier shift required to create QRIS intent
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$this->invoice->id}/qris-intents", ['amount' => 75000])
            ->assertSessionHasErrors('shift');

        $this->actingAs($this->cashier)
            ->post('/billing/shifts/open', ['opening_cash' => 50000])
            ->assertRedirect('/billing/shifts');

        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$this->invoice->id}/qris-intents", ['amount' => 75000])
            ->assertRedirect("/billing/invoices/{$this->invoice->id}");

        $localIntent = PaymentIntent::query()->where('invoice_id', $this->invoice->id)->firstOrFail();
        $cloudIntent = CloudPaymentIntent::query()->findOrFail($localIntent->cloud_payment_intent_id);

        $this->assertSame('pending', $localIntent->payment_status);
        $this->assertNotEmpty($localIntent->provider_reference['qr_payload'] ?? null);
        // Zero patient PII stored in cloud
        $cloudJson = json_encode($cloudIntent->toArray());
        $this->assertStringNotContainsString('Pasien QRIS Rahasia', $cloudJson);
        $this->assertStringNotContainsString('3201010101010009', $cloudJson);

        // Invalid signature must return 401 and leave intent pending
        $invalidPayload = $this->gateway->buildSandboxWebhookPayload($localIntent->order_id, 75000, 'settlement', 'txn-invalid-1');
        $invalidPayload['signature_key'] = str_repeat('a', 128);
        $this->postJson('/api/cloud/v1/webhooks/midtrans', $invalidPayload)->assertStatus(401);
        $this->assertSame('pending', $cloudIntent->fresh()->payment_status);
        $this->assertSame(1, WebhookEvent::query()->where('signature_verified', false)->count());

        // Valid SHA-512 webhook persists event & marks cloud intent paid (local not yet synced -> outage simulation)
        $validPayload = $this->gateway->buildSandboxWebhookPayload($localIntent->order_id, 75000, 'settlement', 'txn-valid-001');
        $this->postJson('/api/cloud/v1/webhooks/midtrans', $validPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'processed');
        $this->assertSame('paid', $cloudIntent->fresh()->payment_status);
        $this->assertSame('pending', $localIntent->fresh()->payment_status);

        // Duplicate webhook replay is idempotent
        $this->postJson('/api/cloud/v1/webhooks/midtrans', $validPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'duplicate_ignored');

        // Out-of-order delayed expire webhook MUST NOT downgrade paid
        $lateExpire = $this->gateway->buildSandboxWebhookPayload($localIntent->order_id, 75000, 'expire', 'txn-expire-late');
        $this->postJson('/api/cloud/v1/webhooks/midtrans', $lateExpire)
            ->assertStatus(200)
            ->assertJsonPath('status', 'out_of_order_ignored');
        $this->assertSame('paid', $cloudIntent->fresh()->payment_status);

        // Local comes back online and pulls pending sync via scheduled command
        Artisan::call('payments:sync-cloud');

        $this->invoice->refresh();
        $localIntent->refresh();
        $cloudIntent->refresh();

        $this->assertSame('paid', $this->invoice->status);
        $this->assertSame(75000.0, $this->invoice->amount_paid);
        $this->assertSame(0.0, $this->invoice->balance_due);
        $this->assertSame('paid', $localIntent->payment_status);
        $this->assertSame('synced', $localIntent->sync_status);
        $this->assertSame('synced', $cloudIntent->sync_status);

        $this->assertSame(1, Payment::query()->where('payment_intent_id', $localIntent->id)->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, SyncAcknowledgement::query()->where('payment_intent_id', $cloudIntent->id)->count());

        // Re-running sync is strictly idempotent
        Artisan::call('payments:sync-cloud');
        $this->assertSame(1, Payment::query()->where('payment_intent_id', $localIntent->id)->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_amount_mismatch_webhook_marks_needs_review_and_does_not_autopay(): void
    {
        $this->actingAs($this->cashier)->post('/billing/shifts/open', ['opening_cash' => 50000]);
        $this->actingAs($this->cashier)->post("/billing/invoices/{$this->invoice->id}/qris-intents", ['amount' => 75000]);

        $localIntent = PaymentIntent::query()->where('invoice_id', $this->invoice->id)->firstOrFail();

        $mismatchPayload = $this->gateway->buildSandboxWebhookPayload($localIntent->order_id, 50000, 'settlement', 'txn-mismatch-1');
        $this->postJson('/api/cloud/v1/webhooks/midtrans', $mismatchPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'needs_review');

        $this->assertSame('needs_review', CloudPaymentIntent::query()->findOrFail($localIntent->cloud_payment_intent_id)->payment_status);
        $this->assertSame(0, Payment::query()->where('payment_intent_id', $localIntent->id)->count());
        $this->assertSame('open', $this->invoice->fresh()->status);
    }

    public function test_clinic_settings_can_toggle_qris_but_cannot_disable_cash(): void
    {
        $cash = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'CASH')->firstOrFail();
        $qris = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'QRIS')->firstOrFail();

        // Cannot disable CASH
        $this->actingAs($this->owner)
            ->patch("/clinic/payment-methods/{$cash->id}/toggle")
            ->assertSessionHasErrors('payment_method');
        $this->assertTrue($cash->fresh()->is_active);

        // Toggle QRIS off
        $this->actingAs($this->owner)
            ->patch("/clinic/payment-methods/{$qris->id}/toggle")
            ->assertRedirect('/clinic/settings');
        $this->assertFalse($qris->fresh()->is_active);

        // Creating QRIS intent while disabled must fail
        $this->actingAs($this->cashier)->post('/billing/shifts/open', ['opening_cash' => 50000]);
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$this->invoice->id}/qris-intents", ['amount' => 75000])
            ->assertSessionHasErrors('qris');
    }

    public function test_cloud_api_requires_service_client_key(): void
    {
        $this->getJson('/api/cloud/v1/payment-intents/pending-sync')->assertStatus(401);

        $this->withHeaders(['X-Clinic-Client-Key' => (string) config('services.cloud_payment.api_key')])
            ->getJson('/api/cloud/v1/payment-intents/pending-sync')
            ->assertOk()
            ->assertJsonStructure(['data']);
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
