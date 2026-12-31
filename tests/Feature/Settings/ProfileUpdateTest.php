<?php

namespace Tests\Feature\Settings;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(): User
    {
        $clinic = Clinic::query()->create([
            'clinic_code' => 'KLINIK-PROF-'.uniqid(),
            'name' => '[NAMA KLINIK]',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'is_active' => true,
        ]);

        return User::factory()->create(['clinic_id' => $clinic->id]);
    }

    public function test_profile_page_is_displayed(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->get('/settings/profile')
            ->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Staf Klinik',
                'email' => 'staf@klinik.local',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();
        $this->assertSame('Staf Klinik', $user->name);
        $this->assertSame('staf@klinik.local', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_self_account_deletion_route_is_disabled(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->delete('/settings/profile', ['password' => 'password'])
            ->assertStatus(405);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
