<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $clinic = Clinic::query()->create([
            'clinic_code' => 'KLINIK-DASH',
            'name' => '[NAMA KLINIK]',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create(['clinic_id' => $clinic->id]));

        $this->get('/dashboard')->assertOk();
    }
}
