<?php

namespace App\Modules\Audit\Providers;

use App\Modules\Audit\Services\AuditLogger;
use App\Support\ModuleServiceProvider;

class AuditServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class);
    }

    protected function moduleName(): string
    {
        return 'Audit';
    }
}
