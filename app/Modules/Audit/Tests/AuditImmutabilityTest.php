<?php

namespace App\Modules\Audit\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_logs_and_access_logs_are_append_only(): void
    {
        $clinic = Clinic::query()->create([
            'clinic_code' => 'KLINIK-TEST',
            'name' => '[NAMA KLINIK]',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['clinic_id' => $clinic->id]);

        $logger = app(AuditLogger::class);
        $activity = $logger->logActivity(
            clinicId: $clinic->id,
            actorUserId: $user->id,
            module: 'auth',
            action: 'user.created',
            newValues: ['password' => 'rahasia-super', 'username' => 'staf1'],
        );

        $this->assertSame('[REDACTED]', $activity->new_values['password']);
        $this->assertSame('staf1', $activity->new_values['username']);

        $access = $logger->logAccess(
            clinicId: $clinic->id,
            userId: $user->id,
            module: 'auth',
            action: 'users.manage',
            granted: false,
            denialReason: 'Tidak memiliki izin.',
        );

        $this->assertDatabaseHas('access_logs', ['id' => $access->id, 'access_granted' => 0]);

        $this->expectException(QueryException::class);
        DB::table('activity_logs')->where('id', $activity->id)->update(['action' => 'tampered']);
    }

    public function test_activity_logs_delete_is_blocked_by_mysql_trigger(): void
    {
        $clinic = Clinic::query()->create([
            'clinic_code' => 'KLINIK-DEL',
            'name' => '[NAMA KLINIK]',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['clinic_id' => $clinic->id]);

        $activity = app(AuditLogger::class)->logActivity(
            clinicId: $clinic->id,
            actorUserId: $user->id,
            module: 'auth',
            action: 'user.logged_in',
        );

        $this->expectException(QueryException::class);
        DB::table('activity_logs')->where('id', $activity->id)->delete();
    }

    public function test_signed_medical_record_cannot_be_updated_or_deleted(): void
    {
        $clinic = Clinic::query()->create([
            'clinic_code' => 'KLINIK-RME',
            'name' => '[NAMA KLINIK]',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'is_active' => true,
        ]);
        $doctor = User::factory()->create(['clinic_id' => $clinic->id]);

        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'clinic_id' => $clinic->id,
            'patient_number' => 'RM-0001',
            'full_name' => 'Pasien Uji',
            'status' => 'active',
        ]);

        $visitId = (string) Str::uuid();
        DB::table('visits')->insert([
            'id' => $visitId,
            'clinic_id' => $clinic->id,
            'visit_number' => 'VIS-0001',
            'patient_id' => $patientId,
            'visit_type' => 'outpatient',
            'registration_type' => 'walk_in',
            'status' => 'in_service',
        ]);

        $recordId = (string) Str::uuid();
        DB::table('medical_records')->insert([
            'id' => $recordId,
            'clinic_id' => $clinic->id,
            'visit_id' => $visitId,
            'patient_id' => $patientId,
            'record_type' => 'doctor_note',
            'author_user_id' => $doctor->id,
            'signed_by' => $doctor->id,
            'signed_at' => now(),
            'status' => 'signed',
            'subjective' => 'Keluhan awal',
        ]);

        try {
            DB::table('medical_records')->where('id', $recordId)->update(['status' => 'voided']);
            $this->fail('Signed medical record should not be updatable.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        $this->expectException(QueryException::class);
        DB::table('medical_records')->where('id', $recordId)->delete();
    }
}
