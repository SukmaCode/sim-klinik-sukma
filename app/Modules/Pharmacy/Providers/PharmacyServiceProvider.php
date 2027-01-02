<?php

namespace App\Modules\Pharmacy\Providers;

use App\Modules\Pharmacy\Contracts\PharmacyBillingQuery;
use App\Modules\Pharmacy\Contracts\PharmacyPrescriptionContract;
use App\Modules\Pharmacy\Services\DispensingService;
use App\Modules\Pharmacy\Services\InventoryService;
use App\Modules\Pharmacy\Services\ProcurementService;
use App\Modules\Pharmacy\Services\StockOpnameService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class PharmacyServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PharmacyPrescriptionContract::class);
        $this->app->singleton(PharmacyBillingQuery::class);
        $this->app->singleton(InventoryService::class);
        $this->app->singleton(DispensingService::class);
        $this->app->singleton(ProcurementService::class);
        $this->app->singleton(StockOpnameService::class);
    }

    protected function moduleName(): string
    {
        return 'Pharmacy';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'pharmacy.index',
            'label' => 'Farmasi & Resep',
            'route' => 'pharmacy.index',
            'icon' => 'pill',
            'permission' => 'prescriptions.dispense',
            'order' => 50,
            'mobilePrimary' => true,
        ]);

        $menus->register([
            'key' => 'pharmacy.inventory',
            'label' => 'Stok & Obat',
            'route' => 'pharmacy.inventory.index',
            'icon' => 'pill',
            'permission' => 'inventory.view',
            'order' => 55,
            'mobilePrimary' => false,
        ]);
    }
}
