<?php

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class BillingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(InvoiceService::class);
        $this->app->singleton(PaymentService::class);
    }

    protected function moduleName(): string
    {
        return 'Billing';
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        $menus->register([
            'key' => 'billing.index',
            'label' => 'Kasir & Tagihan',
            'route' => 'billing.index',
            'icon' => 'receipt',
            'permission' => 'invoices.view',
            'order' => 60,
            'mobilePrimary' => true,
        ]);
    }
}
