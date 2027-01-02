<?php

namespace App\Modules\Audit\Providers;

use App\Modules\Audit\Services\AuditLogger;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class AuditServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class);
    }

    protected function moduleName(): string
    {
        return 'Audit';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'audit.index',
            'label' => 'Log Audit',
            'route' => 'audit.index',
            'icon' => 'shield-check',
            'permission' => 'audit.view',
            'order' => 75,
            'mobilePrimary' => false,
        ]);
    }
}
