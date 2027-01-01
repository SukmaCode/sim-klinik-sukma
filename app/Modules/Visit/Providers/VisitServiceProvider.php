<?php

namespace App\Modules\Visit\Providers;

use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Services\QueueService;
use App\Modules\Visit\Services\VisitRegistrationService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class VisitServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(VisitGateway::class);
        $this->app->singleton(VisitRegistrationService::class);
        $this->app->singleton(QueueService::class);
    }

    protected function moduleName(): string
    {
        return 'Visit';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'visits.index',
            'label' => 'Pendaftaran & Antrean',
            'route' => 'visits.index',
            'icon' => 'clipboard-list',
            'permission' => 'visits.view',
            'order' => 20,
            'mobilePrimary' => true,
        ]);
    }
}
