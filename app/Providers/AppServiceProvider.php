<?php

namespace App\Providers;

use App\Models\User;
use App\Support\ClinicContext;
use App\Support\MenuRegistry;
use App\Support\NumberGenerator;
use App\Support\SystemHealthSnapshot;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MenuRegistry::class);
        $this->app->singleton(ClinicContext::class);
        $this->app->singleton(NumberGenerator::class);
        $this->app->singleton(SystemHealthSnapshot::class);

        $modules = config('modules.modules', []);
        foreach ($modules as $meta) {
            if (($meta['enabled'] ?? false) && isset($meta['provider']) && class_exists($meta['provider'])) {
                $this->app->register($meta['provider']);
            }
        }
    }

    public function boot(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if (! $user->isActive()) {
                return false;
            }

            if ($user->hasPermission($ability)) {
                return true;
            }

            return null;
        });
    }
}
