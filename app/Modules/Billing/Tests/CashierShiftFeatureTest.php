<?php

namespace App\Modules\Billing\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Patient\Models\Patient;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashierShiftFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $cashier;

    private User $owner;

    private PaymentMethod $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->cashier = $this->createUser('kasir', 'Kasir Shift');
        $this->owner = $this->createUser('owner', 'Owner Shift');
        $this->cash = PaymentMethod::query()->where('clinic_id', $this->clinic->id)->where('code', 'CASH')->firstOrFail();
    }

    public function test_mandatory_shift_gate_reconciliation_and_review(): void
    {
        $patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202702-0900',
            'full_name' => 'Pasien Shift Uji',
            'status' => 'active',
        ]);

        $invoice = Invoice::query()->create([
            'clinic_id' => $this->clinic->id,
            'invoice_number' => 'INV-SHF-001',
            'patient_id' => $patient->id,
            'status' => 'open',
            'subtotal' => 50000,
            'total_amount' => 50000,
            'amount_paid' => 0,
            'balance_due' => 50000,
            'issued_at' => now(),
            'created_by' => $this->cashier->id,
        ]);

        // Payment blocked before opening shift
        $this->actingAs($this->cashier)->post("/billing/invoices/{$invoice->id}/payments", [
            'payment_method_id' => $this->cash->id,
            'amount' => 50000,
        ])->assertSessionHasErrors('shift');

        // Open shift with 200.000
        $this->actingAs($this->cashier)->post('/billing/shifts/open', ['opening_cash' => 200000])->assertRedirect('/billing/shifts');
        $shift = CashierShift::query()->where('cashier_user_id', $this->cashier->id)->firstOrFail();

        // Cannot open second shift while one is open
        $this->actingAs($this->cashier)->post('/billing/shifts/open', ['opening_cash' => 50000])->assertSessionHasErrors('shift');

        // Cash payment 50.000 + cash_in 15.000 - cash_out 5.000 - refund 10.000 => expected 250.000
        $this->actingAs($this->cashier)->post("/billing/invoices/{$invoice->id}/payments", [
            'payment_method_id' => $this->cash->id,
            'amount' => 50000,
        ])->assertRedirect();

        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame($shift->id, $payment->cashier_shift_id);

        $this->actingAs($this->cashier)->post("/billing/shifts/{$shift->id}/transactions", [
            'transaction_type' => 'cash_in',
            'amount' => 15000,
            'reason' => 'Tambah uang receh kembalian',
        ])->assertRedirect();

        $this->actingAs($this->cashier)->post("/billing/shifts/{$shift->id}/transactions", [
            'transaction_type' => 'cash_out',
            'amount' => 5000,
            'reason' => 'Beli amplop struk darurat',
        ])->assertRedirect();

        $this->actingAs($this->owner)->post("/billing/payments/{$payment->id}/refunds", [
            'amount' => 10000,
            'reason' => 'Kelebihan bayar tunai',
        ])->assertRedirect();

        // Close shift with actual 248.000 => difference -2.000
        $this->actingAs($this->cashier)->post("/billing/shifts/{$shift->id}/close", [
            'actual_cash' => 248000,
            'closing_notes' => 'Selisih kecil pembulatan',
        ])->assertRedirect();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => 'closed',
            'expected_cash' => '250000.00',
            'actual_cash' => '248000.00',
            'cash_difference' => '-2000.00',
        ]);

        // Cashier cannot review; owner can review
        $this->actingAs($this->cashier)->post("/billing/shifts/{$shift->id}/review")->assertStatus(403);
        $this->actingAs($this->owner)->post("/billing/shifts/{$shift->id}/review")->assertRedirect();
        $this->assertDatabaseHas('cashier_shifts', ['id' => $shift->id, 'status' => 'reviewed']);
    }

    private function createUser(string $slug, string $name): User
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
