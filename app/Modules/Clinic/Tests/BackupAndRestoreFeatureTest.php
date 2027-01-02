<?php

namespace App\Modules\Clinic\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\BackupLog;
use App\Modules\Clinic\Services\BackupService;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BackupAndRestoreFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $techSupport;

    private User $doctor;

    /** @var list<string> */
    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->owner = $this->createUserWithRole('owner', 'owner_bak');
        $this->techSupport = $this->createUserWithRole('technical_support', 'tech_bak');
        $this->doctor = $this->createUserWithRole('dokter', 'dokter_bak');
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_rbac_and_policy_management(): void
    {
        $this->actingAs($this->doctor)->get('/clinic/backups')->assertStatus(403);

        $this->actingAs($this->techSupport)
            ->get('/clinic/backups')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Clinic::BackupsIndex', false));

        $this->actingAs($this->owner)
            ->put('/clinic/backups/policy', [
                'schedule_enabled' => true,
                'retention_days' => 21,
                'rpo_target_minutes' => 30,
                'rto_target_minutes' => 90,
                'offsite_copy_path' => '',
            ])
            ->assertRedirect('/clinic/backups');

        $policy = app(BackupService::class)->getPolicy($this->clinic->id);
        $this->assertSame(21, $policy['retention_days']);
        $this->assertSame(30, $policy['rpo_target_minutes']);
    }

    public function test_encrypted_full_backup_tamper_detection_sandbox_restore_and_download(): void
    {
        // Put a sample patient document file to verify files backup + SHA-256
        $docDir = storage_path('app/private/patient-documents/test-backup-verify');
        if (! is_dir($docDir)) {
            mkdir($docDir, 0750, true);
        }
        $sampleDoc = $docDir.'/sample.txt';
        file_put_contents($sampleDoc, 'RAHASIA-DOKUMEN-PASIEN-UJI');
        $this->createdFiles[] = $sampleDoc;

        $this->actingAs($this->owner)
            ->post('/clinic/backups', [
                'backup_type' => 'full',
                'auto_verify' => false,
            ])
            ->assertRedirect('/clinic/backups');

        $log = BackupLog::query()->where('clinic_id', $this->clinic->id)->latest('started_at')->firstOrFail();
        $this->assertSame('succeeded', $log->status);
        $this->assertGreaterThan(0, (int) $log->size_bytes);
        $this->assertSame(64, strlen((string) $log->checksum));

        $absPath = app(BackupService::class)->resolveDownloadPath($log);
        $this->createdFiles[] = $absPath;

        // Raw archive must be encrypted (no plaintext table names or patient file contents)
        $rawCipher = file_get_contents($absPath) ?: '';
        $this->assertStringStartsWith('SIMKBK01', $rawCipher);
        $this->assertStringNotContainsString('RAHASIA-DOKUMEN-PASIEN-UJI', $rawCipher);
        $this->assertStringNotContainsString('CREATE TABLE `patients`', $rawCipher);

        // Verify with live isolated SQL restore into sim_klinik_restore_verify
        $this->actingAs($this->owner)
            ->post("/clinic/backups/{$log->id}/verify", ['restore_test' => true])
            ->assertRedirect('/clinic/backups')
            ->assertSessionHas('success');

        $log->refresh();
        $this->assertSame('verified', $log->status);
        $this->assertNotNull($log->verified_at);

        // Download endpoint works and logs audit
        $this->actingAs($this->owner)
            ->get("/clinic/backups/{$log->id}/download")
            ->assertOk();
        $this->assertDatabaseHas('activity_logs', [
            'clinic_id' => $this->clinic->id,
            'action' => 'backup.downloaded',
            'record_id' => $log->id,
        ]);

        // Tampering 1 byte must be rejected by checksum check
        $tampered = $rawCipher;
        $lastIdx = strlen($tampered) - 1;
        $tampered[$lastIdx] = chr(ord($tampered[$lastIdx]) ^ 0xFF);
        file_put_contents($absPath, $tampered);

        $this->expectException(ValidationException::class);
        app(BackupService::class)->verifyBackup($log, $this->owner, false);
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
