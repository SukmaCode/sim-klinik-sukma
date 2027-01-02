<?php

namespace App\Modules\Auth\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Auth\Services\TotpService;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MfaAuthFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $staff;

    private TotpService $totp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);
        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->totp = app(TotpService::class);

        $this->owner = $this->createUserWithRole('owner', 'owner_mfa');
        $this->staff = $this->createUserWithRole('kasir', 'kasir_mfa');
    }

    public function test_optional_mfa_allows_direct_login_when_disabled(): void
    {
        $this->post('/login', [
            'identifier' => 'kasir_mfa',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->staff);
    }

    public function test_user_can_setup_confirm_and_login_with_totp_and_recovery_code(): void
    {
        // Begin setup
        $this->actingAs($this->staff)
            ->post('/settings/mfa/setup')
            ->assertRedirect('/settings/mfa');

        $secret = session('mfa.setup_secret');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);

        // Wrong code must be rejected
        $this->actingAs($this->staff)
            ->post('/settings/mfa/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        // Confirm with valid RFC 6238 code
        $validCode = $this->totp->currentCode($secret);
        $confirmResponse = $this->actingAs($this->staff)
            ->post('/settings/mfa/confirm', ['code' => $validCode])
            ->assertRedirect('/settings/mfa');

        $recoveryCodes = session('mfa_recovery_codes');
        $this->assertIsArray($recoveryCodes);
        $this->assertCount(8, $recoveryCodes);
        $confirmResponse->assertSessionHas('success');

        $this->staff->refresh();
        $this->assertTrue($this->staff->mfa_enabled);
        $this->assertNotNull($this->staff->mfa_secret_encrypted);
        $this->assertSame($secret, Crypt::decryptString($this->staff->mfa_secret_encrypted));

        // Logout & test two-step TOTP login
        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', [
            'identifier' => 'kasir_mfa',
            'password' => 'password',
        ])->assertRedirect('/login/mfa');

        $this->assertGuest();

        $this->get('/login/mfa')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth::MfaChallenge', false));

        // Invalid TOTP rejected
        $this->post('/login/mfa', ['code' => '111111', 'mode' => 'totp'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // Valid TOTP completes login
        $this->post('/login/mfa', [
            'code' => $this->totp->currentCode($secret),
            'mode' => 'totp',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->staff);

        // Logout & test single-use recovery code login
        $this->post('/logout');
        $this->post('/login', ['identifier' => 'kasir_mfa', 'password' => 'password'])
            ->assertRedirect('/login/mfa');

        $firstRecovery = $recoveryCodes[0];
        $this->post('/login/mfa', [
            'code' => $firstRecovery,
            'mode' => 'recovery',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->staff);

        $this->assertDatabaseHas('activity_logs', [
            'clinic_id' => $this->clinic->id,
            'action' => 'user.mfa_recovery_used',
            'record_id' => $this->staff->id,
        ]);

        // Reusing the same recovery code must fail
        $this->post('/logout');
        $this->post('/login', ['identifier' => 'kasir_mfa', 'password' => 'password'])
            ->assertRedirect('/login/mfa');
        $this->post('/login/mfa', [
            'code' => $firstRecovery,
            'mode' => 'recovery',
        ])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_owner_can_reset_user_mfa_and_user_can_self_disable(): void
    {
        $secret = $this->totp->generateSecret();
        $this->staff->forceFill([
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Crypt::encryptString($secret),
            'mfa_recovery_codes_encrypted' => Crypt::encryptString(json_encode($this->totp->hashRecoveryCodes(['ABCD-1234']))),
            'mfa_confirmed_at' => now(),
        ])->save();

        // Owner reset requires audit reason
        $this->actingAs($this->owner)
            ->post("/users/{$this->staff->id}/reset-mfa", ['reason' => 'ok'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->owner)
            ->post("/users/{$this->staff->id}/reset-mfa", ['reason' => 'Ponsel autentikator staf hilang'])
            ->assertRedirect('/users');

        $this->staff->refresh();
        $this->assertFalse($this->staff->mfa_enabled);
        $this->assertNull($this->staff->mfa_secret_encrypted);
        $this->assertDatabaseHas('activity_logs', [
            'clinic_id' => $this->clinic->id,
            'action' => 'user.mfa_reset',
            'record_id' => $this->staff->id,
        ]);

        // Re-enable then test self-disable requiring current password
        $this->staff->forceFill([
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Crypt::encryptString($secret),
            'mfa_confirmed_at' => now(),
        ])->save();

        $this->actingAs($this->staff)
            ->delete('/settings/mfa', ['current_password' => 'salah'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($this->staff)
            ->delete('/settings/mfa', ['current_password' => 'password'])
            ->assertRedirect('/settings/mfa');

        $this->staff->refresh();
        $this->assertFalse($this->staff->mfa_enabled);
    }

    private function createUserWithRole(string $roleSlug, string $username): User
    {
        $role = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', $roleSlug)->firstOrFail();

        $user = User::query()->create([
            'clinic_id' => $this->clinic->id,
            'name' => ucfirst($username),
            'username' => $username,
            'email' => "{$username}@klinik.local",
            'password' => Hash::make('password'),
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
