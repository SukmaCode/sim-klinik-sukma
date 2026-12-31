<?php

namespace App\Support;

use App\Models\Clinic;
use Illuminate\Http\Request;

class ClinicContext
{
    public function currentClinic(?Request $request = null): ?Clinic
    {
        $user = ($request ?? request())->user();

        if ($user?->clinic_id) {
            return $user->relationLoaded('clinic') ? $user->clinic : $user->clinic()->first();
        }

        return Clinic::query()->where('is_active', true)->orderBy('created_at')->first();
    }

    public function currentClinicId(?Request $request = null): ?string
    {
        return $this->currentClinic($request)?->id;
    }
}
