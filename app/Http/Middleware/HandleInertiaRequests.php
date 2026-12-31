<?php

namespace App\Http\Middleware;

use App\Support\ClinicContext;
use App\Support\MenuRegistry;
use App\Support\SystemHealthSnapshot;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $clinic = app(ClinicContext::class)->currentClinic($request);
        $menus = app(MenuRegistry::class)->forUser($user);
        $systemStatus = app(SystemHealthSnapshot::class)->current();
        $role = $user?->primaryRole();

        return [
            ...parent::share($request),
            'name' => config('app.name', 'SIM Klinik'),
            'clinic' => $clinic ? [
                'id' => $clinic->id,
                'clinic_code' => $clinic->clinic_code,
                'name' => $clinic->name,
                'timezone' => $clinic->timezone,
            ] : [
                'id' => null,
                'clinic_code' => 'KLINIK',
                'name' => '[NAMA KLINIK]',
                'timezone' => 'Asia/Jakarta',
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'clinic_id' => $user->clinic_id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'status' => $user->status,
                    'mfa_enabled' => $user->mfa_enabled,
                    'role' => $role ? [
                        'id' => $role->id,
                        'slug' => $role->slug,
                        'name' => $role->name,
                    ] : null,
                ] : null,
                'permissions' => $user ? $user->permissionNames() : [],
                'menus' => $menus,
            ],
            'systemStatus' => $systemStatus,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
