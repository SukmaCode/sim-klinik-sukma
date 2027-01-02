<?php

namespace App\Modules\Visit\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Patient\Models\Patient;
use App\Modules\Visit\Events\QueueUpdated;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\QueueType;
use Database\Seeders\ClinicMasterSeeder;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QueueDisplayAndBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_display_and_broadcast_protect_patient_privacy(): void
    {
        Event::fake([QueueUpdated::class]);

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class, ClinicMasterSeeder::class]);
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $role = Role::query()->where('clinic_id', $clinic->id)->where('slug', 'administrasi')->firstOrFail();
        $admin = User::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Admin Display']);
        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $clinic->id,
            'user_id' => $admin->id,
            'role_id' => $role->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);

        $patient = Patient::query()->create([
            'clinic_id' => $clinic->id,
            'patient_number' => 'RM-202702-9999',
            'full_name' => 'Budi Santoso Rahasia',
            'status' => 'active',
        ]);
        $poli = QueueType::query()->where('clinic_id', $clinic->id)->where('code', 'A')->firstOrFail();

        $this->actingAs($admin)->post('/visits', [
            'patient_id' => $patient->id,
            'queue_type_id' => $poli->id,
            'payment_guarantee' => 'Umum',
            'chief_complaint' => 'Diagnosis Rahasia',
        ])->assertRedirect('/visits');

        Event::assertDispatched(QueueUpdated::class, function (QueueUpdated $event): bool {
            $payload = $event->broadcastWith();

            return $payload['patient_initials'] === 'B. S. R.'
                && ! array_key_exists('full_name', $payload)
                && ! array_key_exists('patient_number', $payload)
                && ! array_key_exists('nik', $payload);
        });

        $entry = QueueEntry::query()->firstOrFail();
        $this->actingAs($admin)->post("/queues/{$entry->id}/action", ['action' => 'call'])->assertRedirect();

        $this->actingAs($admin)
            ->get('/visits/display')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Visit::QueueDisplay', false)
                ->has('activeCalls', 1)
                ->where('activeCalls.0.patient_initials', 'B. S. R.')
                ->missing('activeCalls.0.full_name')
                ->missing('activeCalls.0.patient_number')
                ->missing('activeCalls.0.chief_complaint')
            );
    }
}
