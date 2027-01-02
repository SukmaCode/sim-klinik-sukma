<?php

namespace App\Modules\Billing\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BillingFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $cashier;

    private User $owner;

    private User $doctor;

    private Visit $visit;

    private PaymentMethod $cash;

    private PaymentMethod $transfer;

    private PaymentMethod $qris;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $this->cashier = $this->createUserWithRole('kasir', 'Kasir Billing');
        $this->owner = $this->createUserWithRole('owner', 'Owner Billing');
        $this->doctor = $this->createUserWithRole('dokter', 'Dr. Billing');

        $this->cash = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'CASH')->firstOrFail();
        $this->transfer = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'TRANSFER')->firstOrFail();
        $this->qris = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'QRIS')->firstOrFail();

        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202701-0300',
            'full_name' => 'Pasien Billing Uji',
            'status' => 'active',
        ]);

        $this->visit = Visit::query()->create([
            'clinic_id' => $this->clinic->id,
            'visit_number' => 'VIS-20270101-0003',
            'patient_id' => $patient->id,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'ready_to_close',
            'payment_guarantee' => 'Umum',
            'registered_at' => now(),
            'created_by' => $this->cashier->id,
        ]);

        $service = ServiceCatalog::query()->where('clinic_id', $this->clinic->id)->where('service_code', 'SRV-UMUM')->firstOrFail();
        app(VisitGateway::class)->addVisitService($this->visit->id, $service->id, $this->cashier);
    }

    public function test_split_payment_receipt_reprint_and_deduplication(): void
    {
        // Generate invoice (50.000 - 5.000 discount = 45.000)
        $this->actingAs($this->cashier)
            ->post("/billing/visits/{$this->visit->id}/invoice", ['discount_amount' => 5000])
            ->assertRedirect();

        $invoice = Invoice::query()->where('visit_id', $this->visit->id)->firstOrFail();
        $this->assertSame(45000.0, $invoice->total_amount);

        // Deduplication: generating again without new items must fail
        $this->actingAs($this->cashier)
            ->post("/billing/visits/{$this->visit->id}/invoice")
            ->assertSessionHasErrors('invoice');

        // Inactive QRIS must be rejected
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/payments", [
                'payment_method_id' => $this->qris->id,
                'amount' => 20000,
            ])
            ->assertSessionHasErrors('payment_method_id');

        // Overpayment rejected
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/payments", [
                'payment_method_id' => $this->cash->id,
                'amount' => 50000,
            ])
            ->assertSessionHasErrors('amount');

        // Mandatory open cashier shift gate: payment without open shift must fail
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/payments", [
                'payment_method_id' => $this->cash->id,
                'amount' => 20000,
            ])
            ->assertSessionHasErrors('shift');

        // Open cashier shift before accepting payments
        $this->actingAs($this->cashier)
            ->post('/billing/shifts/open', ['opening_cash' => 100000])
            ->assertRedirect('/billing/shifts');

        // Split payment #1: Cash 20.000 -> partially_paid
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/payments", [
                'payment_method_id' => $this->cash->id,
                'amount' => 20000,
                'idempotency_key' => '',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'partially_paid',
            'amount_paid' => '20000.00',
            'balance_due' => '25000.00',
        ]);

        // Empty idempotency_key must be stored as NULL
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'provider' => null,
            'idempotency_key' => null,
        ]);

        // Split payment #2: Transfer 25.000 -> paid
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/payments", [
                'payment_method_id' => $this->transfer->id,
                'amount' => 25000,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'paid',
            'amount_paid' => '45000.00',
            'balance_due' => '0.00',
        ]);

        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $receipt = Receipt::query()->where('payment_id', $payment->id)->firstOrFail();

        // Reprint appends log without creating new payment
        $this->actingAs($this->cashier)->post("/billing/receipts/{$receipt->id}/reprint")->assertRedirect();
        $this->assertSame(2, Payment::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(2, DB::table('receipt_print_logs')->where('receipt_id', $receipt->id)->count());
        $this->assertDatabaseHas('receipt_print_logs', ['receipt_id' => $receipt->id, 'print_type' => 'reprint']);

        // Append-only trigger blocks UPDATE on receipt_print_logs
        $this->expectException(QueryException::class);
        DB::table('receipt_print_logs')->where('receipt_id', $receipt->id)->update(['print_type' => 'original']);
    }

    public function test_void_and_refund_rbac_and_cumulative_cap(): void
    {
        $this->actingAs($this->cashier)->post("/billing/visits/{$this->visit->id}/invoice");
        $invoice = Invoice::query()->where('visit_id', $this->visit->id)->firstOrFail();

        // Doctor has no billing access
        $this->actingAs($this->doctor)->get('/billing')->assertStatus(403);

        // Cashier cannot void
        $this->actingAs($this->cashier)
            ->post("/billing/invoices/{$invoice->id}/void", ['reason' => 'Salah buat'])
            ->assertStatus(403);

        // Open cashier shift before accepting payment
        $this->actingAs($this->cashier)->post('/billing/shifts/open', ['opening_cash' => 100000])->assertRedirect('/billing/shifts');

        // Pay partial 20.000
        $this->actingAs($this->cashier)->post("/billing/invoices/{$invoice->id}/payments", [
            'payment_method_id' => $this->cash->id,
            'amount' => 20000,
        ]);
        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();

        // Owner cannot void invoice that already has payments
        $this->actingAs($this->owner)
            ->post("/billing/invoices/{$invoice->id}/void", ['reason' => 'Coba void'])
            ->assertSessionHasErrors('invoice');

        // Cashier cannot refund
        $this->actingAs($this->cashier)
            ->post("/billing/payments/{$payment->id}/refunds", ['amount' => 10000, 'reason' => 'Coba refund'])
            ->assertStatus(403);

        // Owner refunds 12.000 -> partially_refunded
        $this->actingAs($this->owner)
            ->post("/billing/payments/{$payment->id}/refunds", ['amount' => 12000, 'reason' => 'Koreksi tarif'])
            ->assertRedirect();

        // Cumulative refund > payment amount rejected
        $this->actingAs($this->owner)
            ->post("/billing/payments/{$payment->id}/refunds", ['amount' => 10000, 'reason' => 'Melebihi sisa'])
            ->assertSessionHasErrors('amount');

        // Refund remaining 8.000 -> refunded, invoice back to open
        $this->actingAs($this->owner)
            ->post("/billing/payments/{$payment->id}/refunds", ['amount' => 8000, 'reason' => 'Pengembalian penuh'])
            ->assertRedirect();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'refunded']);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'open',
            'amount_paid' => '0.00',
            'balance_due' => '50000.00',
        ]);

        // Now owner can void the invoice since amount_paid == 0
        $this->actingAs($this->owner)
            ->post("/billing/invoices/{$invoice->id}/void", ['reason' => 'Pasien batal setelah refund penuh'])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'void']);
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
