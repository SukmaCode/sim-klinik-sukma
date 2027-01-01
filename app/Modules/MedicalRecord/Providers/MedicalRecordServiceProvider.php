<?php

namespace App\Modules\MedicalRecord\Providers;

use App\Modules\MedicalRecord\Services\MedicalRecordService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class MedicalRecordServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MedicalRecordService::class);
    }

    protected function moduleName(): string
    {
        return 'MedicalRecord';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'medical-records.index',
            'label' => 'Rawat Jalan & RME',
            'route' => 'rme.index',
            'icon' => 'stethoscope',
            'permission' => 'medical_records.view',
            'order' => 40,
            'mobilePrimary' => true,
        ]);
    }
}
