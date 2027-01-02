<?php

namespace App\Modules\Patient\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientDocument;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientDocumentSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $admin;

    private User $accountant;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->admin = $this->createUser('administrasi', 'Admin Dokumen');
        $this->accountant = $this->createUser('akuntan', 'Akuntan Dokumen');
        $this->patient = Patient::query()->create([
            'clinic_id' => $this->clinic->id,
            'patient_number' => 'RM-202702-0800',
            'full_name' => 'Pasien Dokumen',
            'status' => 'active',
        ]);
    }

    public function test_upload_download_delete_private_document_and_append_only_log(): void
    {
        Storage::fake('private');

        // Reject unauthorized role
        $this->actingAs($this->accountant)->post("/patients/{$this->patient->id}/documents", [
            'document_type' => 'ktp',
            'file' => UploadedFile::fake()->create('ktp.pdf', 100, 'application/pdf'),
        ])->assertStatus(403);

        // Reject invalid mime type
        $this->actingAs($this->admin)->post("/patients/{$this->patient->id}/documents", [
            'document_type' => 'other',
            'file' => UploadedFile::fake()->create('bad.exe', 10, 'application/octet-stream'),
        ])->assertSessionHasErrors('file');

        // Valid upload
        $this->actingAs($this->admin)->post("/patients/{$this->patient->id}/documents", [
            'document_type' => 'ktp',
            'file' => UploadedFile::fake()->create('ktp-pasien.pdf', 120, 'application/pdf'),
        ])->assertRedirect("/patients/{$this->patient->id}");

        $doc = PatientDocument::query()->where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertNotNull($doc->sha256_hash);
        Storage::disk('private')->assertExists($doc->file_path);

        // Download authorized & logged
        $this->actingAs($this->admin)->get("/patients/{$this->patient->id}/documents/{$doc->id}/download")->assertOk();
        $this->assertDatabaseHas('document_access_logs', ['document_id' => $doc->id, 'action' => 'download']);

        // Soft delete hides download
        $this->actingAs($this->admin)->delete("/patients/{$this->patient->id}/documents/{$doc->id}")->assertRedirect();
        $this->assertNotNull($doc->fresh()->deleted_at);
        $this->actingAs($this->admin)->get("/patients/{$this->patient->id}/documents/{$doc->id}/download")->assertStatus(403);

        // Append-only trigger blocks UPDATE on document_access_logs
        $this->expectException(QueryException::class);
        DB::table('document_access_logs')->where('document_id', $doc->id)->update(['action' => 'view']);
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
