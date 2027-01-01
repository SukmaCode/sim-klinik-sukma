<?php

namespace App\Modules\Patient\Providers;

use App\Modules\Patient\Contracts\PatientSummaryQuery;
use App\Modules\Patient\Services\PatientService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class PatientServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PatientService::class);
        $this->app->singleton(PatientSummaryQuery::class);
    }

    protected function moduleName(): string
    {
        return 'Patient';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'patients.index',
            'label' => 'Data Pasien',
            'route' => 'patients.index',
            'icon' => 'user-round',
            'permission' => 'patients.view',
            'order' => 30,
            'mobilePrimary' => true,
        ]);
    }
}
