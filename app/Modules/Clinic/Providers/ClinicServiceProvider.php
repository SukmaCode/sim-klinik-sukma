<?php

namespace App\Modules\Clinic\Providers;

use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Clinic\Services\BackupService;
use App\Modules\Clinic\Services\ClinicMasterService;
use App\Modules\Clinic\Services\HealthCheckService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class ClinicServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClinicCatalogQuery::class);
        $this->app->singleton(ClinicMasterService::class);
        $this->app->singleton(HealthCheckService::class);
        $this->app->singleton(BackupService::class);
    }

    protected function moduleName(): string
    {
        return 'Clinic';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'clinic.schedules',
            'label' => 'Jadwal Dokter',
            'route' => 'clinic.schedules.index',
            'icon' => 'calendar',
            'order' => 65,
            'mobilePrimary' => false,
        ]);

        $menus->register([
            'key' => 'clinic.settings',
            'label' => 'Pengaturan Klinik',
            'route' => 'clinic.settings.index',
            'icon' => 'building',
            'permission' => 'system.settings.manage',
            'order' => 80,
            'mobilePrimary' => false,
        ]);

        $menus->register([
            'key' => 'clinic.backups',
            'label' => 'Backup & Pemulihan',
            'route' => 'clinic.backups.index',
            'icon' => 'server',
            'permission' => 'system.settings.manage',
            'order' => 84,
            'mobilePrimary' => false,
        ]);
    }
}
