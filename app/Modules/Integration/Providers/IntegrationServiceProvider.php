<?php

namespace App\Modules\Integration\Providers;

use App\Modules\Integration\Contracts\IntegrationOutbox;
use App\Modules\Integration\Services\BpjsFktpAdapter;
use App\Modules\Integration\Services\IntegrationConfigService;
use App\Modules\Integration\Services\OutboxService;
use App\Modules\Integration\Services\SatusehatFhirAdapter;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class IntegrationServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BpjsFktpAdapter::class);
        $this->app->singleton(SatusehatFhirAdapter::class);
        $this->app->singleton(IntegrationConfigService::class);
        $this->app->singleton(OutboxService::class);
        $this->app->bind(IntegrationOutbox::class, OutboxService::class);
    }

    protected function moduleName(): string
    {
        return 'Integration';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'integrations.index',
            'label' => 'Integrasi Eksternal',
            'route' => 'integrations.index',
            'icon' => 'settings',
            'permission' => 'system.settings.manage',
            'order' => 82,
            'mobilePrimary' => false,
        ]);
    }
}
