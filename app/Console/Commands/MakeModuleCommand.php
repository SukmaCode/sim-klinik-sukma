<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MakeModuleCommand extends Command
{
    protected $signature = 'make:module {name : Nama modul dalam format StudlyCase}';

    protected $description = 'Buat struktur modul baru pada app/Modules sesuai arsitektur Modular Monolith SIM Klinik';

    public function handle(): int
    {
        $name = Str::studly($this->argument('name'));
        $slug = Str::kebab($name);
        $basePath = app_path("Modules/{$name}");

        if (File::exists($basePath)) {
            $this->error("Modul {$name} sudah ada di {$basePath}.");

            return self::FAILURE;
        }

        $directories = [
            'Http/Controllers',
            'Http/Requests',
            'Models',
            'Providers',
            'Resources/js/Pages',
            'Routes',
            'Services',
            'Tests',
        ];

        foreach ($directories as $directory) {
            File::makeDirectory("{$basePath}/{$directory}", 0755, true);
        }

        File::put("{$basePath}/Providers/{$name}ServiceProvider.php", <<<PHP
        <?php

        namespace App\\Modules\\{$name}\\Providers;

        use App\\Support\\MenuRegistry;
        use App\\Support\\ModuleServiceProvider;

        class {$name}ServiceProvider extends ModuleServiceProvider
        {
            protected function moduleName(): string
            {
                return '{$name}';
            }

            protected function registerMenus(MenuRegistry \$menus): void
            {
                // Daftarkan menu modul di sini setelah route dan permission siap.
            }
        }
        PHP);

        File::put("{$basePath}/Routes/web.php", <<<PHP
        <?php

        use Illuminate\\Support\\Facades\\Route;
        use App\\Modules\\{$name}\\Http\\Controllers\\{$name}Controller;

        Route::middleware(['auth'])->prefix('{$slug}')->name('{$slug}.')->group(function () {
            Route::get('/', [{$name}Controller::class, 'index'])->name('index');
        });
        PHP);

        File::put("{$basePath}/Http/Controllers/{$name}Controller.php", <<<PHP
        <?php

        namespace App\\Modules\\{$name}\\Http\\Controllers;

        use App\\Http\\Controllers\\Controller;
        use Inertia\\Inertia;
        use Inertia\\Response;

        class {$name}Controller extends Controller
        {
            public function index(): Response
            {
                return Inertia::render('{$name}::Index');
            }
        }
        PHP);

        File::put("{$basePath}/Resources/js/Pages/Index.tsx", <<<TSX
        import ClinicShell from '@/layouts/clinic-shell';
        import { Head } from '@inertiajs/react';

        export default function {$name}Index() {
            return (
                <ClinicShell title="{$name}">
                    <Head title="{$name}" />
                    <section className="rounded-[12px] border border-[#D5DFDC] bg-white p-6">
                        <h1 className="text-2xl font-bold text-[#162220]">{$name}</h1>
                        <p className="mt-2 text-base text-[#465753]">Modul siap dikembangkan.</p>
                    </section>
                </ClinicShell>
            );
        }
        TSX);

        File::put("{$basePath}/Tests/{$name}FeatureTest.php", <<<PHP
        <?php

        namespace App\\Modules\\{$name}\\Tests;

        use Illuminate\\Foundation\\Testing\\RefreshDatabase;
        use Tests\\TestCase;

        class {$name}FeatureTest extends TestCase
        {
            use RefreshDatabase;

            public function test_module_requires_authentication(): void
            {
                \$this->get('/{$slug}')->assertRedirect('/login');
            }
        }
        PHP);

        $this->info("Modul {$name} berhasil dibuat di app/Modules/{$name}.");
        $this->line('Langkah berikutnya: aktifkan modul pada config/modules.php.');

        return self::SUCCESS;
    }
}
