<?php

namespace Database\Factories;

use App\Models\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'clinic_id' => fn () => Clinic::query()->first()?->id ?? Clinic::query()->create([
                'clinic_code' => 'KLINIK-'.Str::upper(Str::random(6)),
                'name' => '[NAMA KLINIK]',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'is_active' => true,
            ])->id,
            'name' => fake()->name(),
            'username' => 'staf_'.Str::lower(Str::random(8)),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'status' => 'active',
            'mfa_enabled' => false,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'inactive',
        ]);
    }
}
