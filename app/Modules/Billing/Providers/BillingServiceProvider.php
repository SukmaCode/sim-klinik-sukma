<?php

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Cloud\Services\CloudPaymentService;
use App\Modules\Billing\Cloud\Services\MidtransQrisGateway;
use App\Modules\Billing\Services\CashierShiftService;
use App\Modules\Billing\Services\CloudPaymentSyncService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Billing\Services\QrisPaymentService;
use App\Support\MenuRegistry;
use App\Support\ModuleServiceProvider;

class BillingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(InvoiceService::class);
        $this->app->singleton(PaymentService::class);
        $this->app->singleton(CashierShiftService::class);
        $this->app->singleton(MidtransQrisGateway::class);
        $this->app->singleton(CloudPaymentService::class);
        $this->app->singleton(CloudPaymentSyncService::class);
        $this->app->singleton(QrisPaymentService::class);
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

        $menus->register([
            'key' => 'billing.shifts',
            'label' => 'Sesi Kasir',
            'route' => 'billing.shifts.index',
            'icon' => 'wallet',
            'permission' => 'payments.create|reports.financial.view',
            'order' => 62,
            'mobilePrimary' => false,
        ]);
    }
}
