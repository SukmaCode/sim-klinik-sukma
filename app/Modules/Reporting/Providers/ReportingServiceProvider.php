<?php

namespace App\Modules\Reporting\Providers;

use App\Modules\Reporting\Contracts\RoleDashboardQuery;
use App\Modules\Reporting\Services\ReportingService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class ReportingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RoleDashboardQuery::class);
        $this->app->singleton(ReportingService::class);
    }

    protected function moduleName(): string
    {
        return 'Reporting';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'reporting.index',
            'label' => 'Laporan',
            'route' => 'reports.index',
            'icon' => 'bar-chart-3',
            'permission' => 'reports.financial.view',
            'order' => 70,
            'mobilePrimary' => false,
        ]);
    }
}
