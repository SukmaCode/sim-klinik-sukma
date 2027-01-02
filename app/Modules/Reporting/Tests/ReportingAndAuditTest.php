<?php

namespace App\Modules\Reporting\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Refund;
use App\Modules\Patient\Models\Patient;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportingAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $accountant;

    private User $doctor;

    private User $cashier;

    private User $techSupport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $this->owner = $this->createUserWithRole('owner', 'Owner Report');
        $this->accountant = $this->createUserWithRole('akuntan', 'Akuntan Report');
        $this->doctor = $this->createUserWithRole('dokter', 'Dr. Report');
        $this->cashier = $this->createUserWithRole('kasir', 'Kasir Report');
        $this->techSupport = $this->createUserWithRole('technical_support', 'Tech Report');

        $cash = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'CASH')->firstOrFail();
        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202702-0500',
            'full_name' => '=CMD("calc") Pasien',
            'status' => 'active',
        ]);

        $invoice = Invoice::query()->create([
            'clinic_id' => $this->clinic->id,
            'invoice_number' => 'INV-REP-001',
            'patient_id' => $patient->id,
            'status' => 'partially_paid',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'amount_paid' => 70000,
            'balance_due' => 30000,
            'issued_at' => now(),
            'created_by' => $this->cashier->id,
        ]);

        InvoiceItem::query()->create([
            'invoice_id' => $invoice->id,
            'item_type' => 'service',
            'item_code_snapshot' => 'SRV-UMUM',
            'description_snapshot' => 'Konsultasi Dokter Umum',
            'quantity' => 1,
            'unit_price' => 50000,
            'line_total' => 50000,
        ]);

        InvoiceItem::query()->create([
            'invoice_id' => $invoice->id,
            'item_type' => 'lab',
            'item_code_snapshot' => 'LAB-GDS',
            'description_snapshot' => 'Gula Darah Sewaktu',
            'quantity' => 1,
            'unit_price' => 25000,
            'line_total' => 25000,
        ]);

        InvoiceItem::query()->create([
            'invoice_id' => $invoice->id,
            'item_type' => 'medicine',
            'item_code_snapshot' => 'OBT-PCM',
            'description_snapshot' => 'Paracetamol',
            'quantity' => 25,
            'unit_price' => 1000,
            'line_total' => 25000,
        ]);

        $payment = Payment::query()->create([
            'clinic_id' => $this->clinic->id,
            'invoice_id' => $invoice->id,
            'payment_method_id' => $cash->id,
            'payment_number' => 'PAY-REP-001',
            'amount' => 80000,
            'status' => 'partially_refunded',
            'paid_at' => now(),
            'processed_by' => $this->cashier->id,
        ]);

        Refund::query()->create([
            'clinic_id' => $this->clinic->id,
            'payment_id' => $payment->id,
            'refund_number' => 'RFD-REP-001',
            'amount' => 10000,
            'status' => 'succeeded',
            'reason' => 'Koreksi pembayaran',
            'requested_by' => $this->owner->id,
            'approved_by' => $this->owner->id,
            'processed_at' => now(),
        ]);
    }

    public function test_reports_rbac_net_revenue_and_csv_sanitization(): void
    {
        $this->actingAs($this->doctor)->get('/reports')->assertStatus(403);
        $this->actingAs($this->cashier)->get('/reports')->assertStatus(403);
        $this->actingAs($this->techSupport)->get('/reports')->assertStatus(403);

        $today = now()->toDateString();

        $this->actingAs($this->accountant)
            ->get("/reports?from={$today}&to={$today}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reporting::ReportsIndex', false)
                ->where('financial.gross_payments', 80000)
                ->where('financial.total_refunds', 10000)
                ->where('financial.net_revenue', 70000)
                ->where('financial.open_receivables_amount', 30000)
            );

        $csvResponse = $this->actingAs($this->owner)
            ->get("/reports/export?from={$today}&to={$today}")
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $content = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\") Pasien", $content);

        $this->assertDatabaseHas('activity_logs', [
            'clinic_id' => $this->clinic->id,
            'actor_user_id' => $this->owner->id,
            'module' => 'reporting',
            'action' => 'reporting.exported',
        ]);
    }

    public function test_role_based_dashboard_and_audit_viewer_rbac(): void
    {
        // Doctor sees clinical & laboratory blocks, NOT financial block
        $this->actingAs($this->doctor)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth::WorkspaceHome', false)
                ->has('dashboard.clinical')
                ->has('dashboard.laboratory')
                ->missing('dashboard.financial')
            );

        // Owner sees financial block, NOT clinical block
        $this->actingAs($this->owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth::WorkspaceHome', false)
                ->has('dashboard.financial')
                ->missing('dashboard.clinical')
            );

        // Audit viewer access control
        $this->actingAs($this->doctor)->get('/audit')->assertStatus(403);
        $this->actingAs($this->cashier)->get('/audit')->assertStatus(403);
        $this->actingAs($this->owner)->get('/audit?tab=activity')->assertOk();
        $this->actingAs($this->accountant)->get('/audit?tab=access')->assertOk();
        $this->actingAs($this->techSupport)->get('/audit?tab=rme_access')->assertOk();
    }

    private function createUserWithRole(string $slug, string $name): User
    {
        $role = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', $slug)->firstOrFail();
        $user = User::factory()->create(['clinic_id' => $this->clinic->id, 'name' => $name]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $this->clinic->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'assigned_at' => now(),
        ]);

        return $user;
    }
}
