<?php

namespace App\Modules\Auth\Providers;

use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\TotpService;
use App\Modules\Auth\Services\UserManagementService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class AuthServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuthService::class);
        $this->app->singleton(TotpService::class);
        $this->app->singleton(UserManagementService::class);
    }

    protected function moduleName(): string
    {
        return 'Auth';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'dashboard',
            'label' => 'Beranda',
            'route' => 'dashboard',
            'icon' => 'home',
            'order' => 10,
            'mobilePrimary' => true,
        ]);

        $menus->register([
            'key' => 'auth.users',
            'label' => 'Pengguna & Peran',
            'route' => 'auth.users.index',
            'icon' => 'users',
            'permission' => 'users.manage',
            'order' => 90,
            'mobilePrimary' => true,
        ]);
    }
}
