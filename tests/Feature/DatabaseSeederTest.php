<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Services\PatientService;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Visit\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_and_renders_all_module_pages(): void
    {
        $this->seed(DatabaseSeeder::class);

        $snapshot = [
            'users' => User::query()->count(),
            'patients' => Patient::query()->count(),
            'visits' => Visit::query()->count(),
            'medical_records' => MedicalRecord::query()->count(),
            'prescriptions' => Prescription::query()->count(),
            'invoices' => Invoice::query()->count(),
            'stock_movements' => DB::table('stock_movements')->count(),
            'queue_calls' => DB::table('queue_calls')->count(),
            'batches_stock' => (float) MedicineBatch::query()->sum('on_hand_quantity'),
        ];

        // Jalankan ulang: wajib idempoten tanpa duplikasi atau error trigger MySQL.
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($snapshot['users'], User::query()->count());
        $this->assertSame($snapshot['patients'], Patient::query()->count());
        $this->assertSame($snapshot['visits'], Visit::query()->count());
        $this->assertSame($snapshot['medical_records'], MedicalRecord::query()->count());
        $this->assertSame($snapshot['prescriptions'], Prescription::query()->count());
        $this->assertSame($snapshot['invoices'], Invoice::query()->count());
        $this->assertSame($snapshot['stock_movements'], DB::table('stock_movements')->count());
        $this->assertSame($snapshot['queue_calls'], DB::table('queue_calls')->count());
        $this->assertSame($snapshot['batches_stock'], (float) MedicineBatch::query()->sum('on_hand_quantity'));

        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->assertSame('Klinik Pratama Sukma', $clinic->name);

        // Semua 9 role sistem punya minimal 1 akun aktif dengan sandi default 'password'.
        foreach (Role::query()->where('clinic_id', $clinic->id)->get() as $role) {
            $activeUser = User::query()
                ->where('clinic_id', $clinic->id)
                ->where('status', 'active')
                ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
                ->first();

            $this->assertNotNull($activeUser, "Role {$role->slug} harus memiliki minimal 1 akun aktif.");
            $this->assertTrue(Hash::check('password', $activeUser->password));
        }

        // NIK terenkripsi & termasking dengan benar.
        $patientWithNik = Patient::query()->where('patient_number', 'RM-202701-0001')->with('identifiers')->firstOrFail();
        $nikRow = $patientWithNik->identifiers->firstWhere('identifier_type', 'nik');
        $this->assertNotNull($nikRow);
        $this->assertSame('3174********0001', app(PatientService::class)->decryptAndMaskNik($nikRow->identifier_value_encrypted));

        // Verifikasi semua halaman utama dapat dibuka tanpa error oleh peran terkait.
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $doctor = User::query()->where('username', 'dokter_umum')->firstOrFail();
        $pharmacist = User::query()->where('username', 'farmasi')->firstOrFail();
        $cashier = User::query()->where('username', 'kasir')->firstOrFail();

        $this->actingAs($owner)->get('/clinic/settings')->assertOk();
        $this->actingAs($owner)->get('/clinic/schedules')->assertOk();
        $this->actingAs($owner)->get('/users')->assertOk();
        $this->actingAs($admin)->get('/patients')->assertOk();
        $this->actingAs($admin)->get('/visits')->assertOk();
        $this->actingAs($doctor)->get('/rme')->assertOk();
        $this->actingAs($pharmacist)->get('/pharmacy')->assertOk();
        $this->actingAs($pharmacist)->get('/pharmacy/inventory')->assertOk();
        $this->actingAs($cashier)->get('/billing')->assertOk();
    }
}
