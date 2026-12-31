<?php

namespace App\Modules\Auth\Tests;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use Database\Seeders\InitialClinicSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Role $ownerRole;

    private Role $adminRole;

    private Role $kasirRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([InitialClinicSeeder::class, RbacSeeder::class]);

        $this->clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();
        $this->ownerRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'owner')->firstOrFail();
        $this->adminRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'administrasi')->firstOrFail();
        $this->kasirRole = Role::query()->where('clinic_id', $this->clinic->id)->where('slug', 'kasir')->firstOrFail();
    }

    public function test_login_screen_renders_and_self_register_is_disabled(): void
    {
        $this->get('/login')->assertStatus(200);
        $this->get('/register')->assertStatus(404);
    }

    public function test_user_can_login_with_username_or_email_and_logout(): void
    {
        $user = $this->createUserWithRole($this->ownerRole, [
            'username' => 'owner_uji',
            'email' => 'owner.uji@klinik.local',
        ]);

        $this->post('/login', [
            'identifier' => 'owner_uji',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'identifier' => 'owner.uji@klinik.local',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->createUserWithRole($this->adminRole, [
            'username' => 'nonaktif',
            'status' => 'inactive',
        ]);

        $this->post('/login', [
            'identifier' => 'nonaktif',
            'password' => 'password',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest();
        $this->assertDatabaseHas('access_logs', [
            'user_id' => $user->id,
            'action' => 'login',
            'access_granted' => 0,
        ]);
    }

    public function test_user_without_permission_gets_403_and_is_logged(): void
    {
        $staff = $this->createUserWithRole($this->adminRole);

        $this->actingAs($staff)
            ->get('/users')
            ->assertStatus(403);

        $this->assertDatabaseHas('access_logs', [
            'user_id' => $staff->id,
            'action' => 'users.manage',
            'access_granted' => 0,
        ]);
    }

    public function test_owner_can_manage_user_with_single_role_and_redacted_audit(): void
    {
        $owner = $this->createUserWithRole($this->ownerRole);

        $this->actingAs($owner)
            ->post('/users', [
                'name' => 'Staf Uji',
                'username' => 'staf_uji',
                'email' => 'staf.uji@klinik.local',
                'phone' => '08120000000',
                'password' => 'SandiAman123',
                'role_id' => $this->adminRole->id,
            ])
            ->assertRedirect('/users');

        $target = User::query()->where('username', 'staf_uji')->firstOrFail();

        $this->assertSame(1, DB::table('user_roles')->where('user_id', $target->id)->count());
        $this->assertSame('administrasi', $target->primaryRole()?->slug);

        $createdLog = DB::table('activity_logs')
            ->where('record_id', $target->id)
            ->where('action', 'user.created')
            ->first();
        $this->assertNotNull($createdLog);
        $this->assertSame('[REDACTED]', json_decode($createdLog->new_values, true)['password']);

        $this->actingAs($owner)
            ->put("/users/{$target->id}", [
                'name' => 'Staf Uji Diperbarui',
                'username' => 'staf_uji',
                'email' => 'staf.uji@klinik.local',
                'phone' => null,
                'password' => '',
                'role_id' => $this->kasirRole->id,
            ])
            ->assertRedirect('/users');

        $target->refresh()->flushPermissionCache();
        $this->assertSame(1, DB::table('user_roles')->where('user_id', $target->id)->count());
        $this->assertSame('kasir', $target->primaryRole()?->slug);

        $this->actingAs($owner)
            ->patch("/users/{$target->id}/status", [
                'status' => 'inactive',
                'reason' => 'Selesai masa kontrak.',
            ])
            ->assertRedirect('/users');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'record_id' => $target->id,
            'action' => 'user.status_changed',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function createUserWithRole(Role $role, array $attributes = []): User
    {
        $user = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            ...$attributes,
        ]);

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
