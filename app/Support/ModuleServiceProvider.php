<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract protected function moduleName(): string;

    public function boot(): void
    {
        $basePath = app_path('Modules/'.$this->moduleName());

        $webRoutes = $basePath.'/Routes/web.php';
        if (is_file($webRoutes)) {
            Route::middleware('web')->group($webRoutes);
        }

        $apiRoutes = $basePath.'/Routes/api.php';
        if (is_file($apiRoutes)) {
            Route::middleware('api')->prefix('api')->group($apiRoutes);
        }

        $migrationsPath = $basePath.'/Database/Migrations';
        if (is_dir($migrationsPath)) {
            $this->loadMigrationsFrom($migrationsPath);
        }

        $this->registerMenus($this->app->make(MenuRegistry::class));
    }

    protected function registerMenus(MenuRegistry $menus): void
    {
        //
    }
}
