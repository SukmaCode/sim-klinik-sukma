<?php

namespace App\Modules\Clinic\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\DoctorSchedule;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ServiceCatalog;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClinicFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Role $ownerRole;

    private Role $adminRole;

    private Role $doctorRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);

        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->ownerRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'owner')->firstOrFail();
        $this->adminRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'administrasi')->firstOrFail();
        $this->doctorRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'dokter')->firstOrFail();
    }

    public function test_staff_without_permission_gets_403_on_settings_but_can_view_schedules(): void
    {
        $admin = $this->createUserWithRole($this->adminRole);

        $this->actingAs($admin)->get('/clinic/schedules')->assertOk();
        $this->actingAs($admin)->get('/clinic/settings')->assertStatus(403);

        $this->assertDatabaseHas('access_logs', [
            'user_id' => $admin->id,
            'action' => 'system.settings.manage',
            'access_granted' => 0,
        ]);
    }

    public function test_owner_can_manage_profile_services_practitioners_schedules_and_health(): void
    {
        $owner = $this->createUserWithRole($this->ownerRole);
        $doctorUser = $this->createUserWithRole($this->doctorRole, ['name' => 'Dokter Praktik Uji']);

        $this->actingAs($owner)
            ->put('/clinic/profile', [
                'name' => 'Klinik Pratama Uji',
                'legal_name' => 'PT Klinik Uji',
                'address' => 'Jl. Kesehatan No. 1',
                'phone' => '021123456',
                'email' => 'info@klinik-uji.local',
                'timezone' => 'Asia/Jakarta',
            ])
            ->assertRedirect('/clinic/settings');

        $this->assertDatabaseHas('clinics', [
            'id' => $this->clinic->id,
            'name' => 'Klinik Pratama Uji',
        ]);

        $this->actingAs($owner)
            ->post('/clinic/services', [
                'service_code' => 'SRV-NEB',
                'name' => 'Tindakan Nebulizer',
                'category' => 'Tindakan',
                'default_price' => 65000,
                'is_billable' => true,
                'is_active' => true,
            ])
            ->assertRedirect('/clinic/settings?tab=services');

        $service = ServiceCatalog::query()->where('service_code', 'SRV-NEB')->firstOrFail();
        $this->assertSame('65000.00', $service->default_price);

        $this->actingAs($owner)
            ->post('/clinic/practitioners', [
                'user_id' => $doctorUser->id,
                'practitioner_type' => 'doctor',
                'license_number' => 'SIP-001',
                'specialty' => 'Dokter Umum',
                'is_active' => true,
            ])
            ->assertRedirect('/clinic/settings?tab=practitioners');

        $practitioner = Practitioner::query()->where('user_id', $doctorUser->id)->firstOrFail();

        $this->actingAs($owner)
            ->post('/clinic/schedules', [
                'practitioner_id' => $practitioner->id,
                'day_of_week' => 1,
                'start_time' => '12:00',
                'end_time' => '09:00',
            ])
            ->assertSessionHasErrors('end_time');

        $this->actingAs($owner)
            ->post('/clinic/schedules', [
                'practitioner_id' => $practitioner->id,
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_duration_min' => 15,
                'quota' => 16,
                'is_active' => true,
            ])
            ->assertRedirect('/clinic/schedules');

        $this->assertSame(1, DoctorSchedule::query()->where('practitioner_id', $practitioner->id)->count());

        $this->actingAs($owner)
            ->post('/clinic/schedule-exceptions', [
                'practitioner_id' => $practitioner->id,
                'exception_date' => '2027-01-04',
                'exception_type' => 'unavailable',
                'reason' => 'Cuti tahunan',
            ])
            ->assertRedirect('/clinic/schedules');

        $this->actingAs($owner)
            ->post('/clinic/health-check')
            ->assertRedirect('/clinic/settings?tab=health');

        $this->assertDatabaseHas('health_check_logs', ['clinic_id' => $this->clinic->id, 'component' => 'database']);
        $this->assertDatabaseHas('health_check_logs', ['clinic_id' => $this->clinic->id, 'component' => 'storage']);
        $this->assertDatabaseHas('health_check_logs', ['clinic_id' => $this->clinic->id, 'component' => 'queue']);
        $this->assertDatabaseHas('activity_logs', ['clinic_id' => $this->clinic->id, 'action' => 'service.created']);
    }

    /** @param array<string, mixed> $attributes */
    private function createUserWithRole(Role $role, array $attributes = []): User
    {
        $user = User::factory()->create(['clinic_id' => $this->clinic->id, ...$attributes]);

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
