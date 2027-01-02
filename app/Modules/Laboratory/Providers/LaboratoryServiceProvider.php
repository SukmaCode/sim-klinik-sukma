<?php

namespace App\Modules\Laboratory\Providers;

use App\Modules\Laboratory\Contracts\LaboratoryBillingQuery;
use App\Modules\Laboratory\Contracts\LaboratoryOrderContract;
use App\Modules\Laboratory\Services\LabMasterService;
use App\Modules\Laboratory\Services\LabWorkflowService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class LaboratoryServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LaboratoryOrderContract::class);
        $this->app->singleton(LaboratoryBillingQuery::class);
        $this->app->singleton(LabMasterService::class);
        $this->app->singleton(LabWorkflowService::class);
    }

    protected function moduleName(): string
    {
        return 'Laboratory';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'laboratory.index',
            'label' => 'Laboratorium',
            'route' => 'lab.index',
            'icon' => 'flask-conical',
            'permission' => 'lab_orders.view',
            'order' => 45,
            'mobilePrimary' => false,
        ]);
    }
}
