<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        $plannedModules = collect(config('modules.modules', []))
            ->filter(fn (array $meta): bool => ! ($meta['enabled'] ?? false))
            ->map(fn (array $meta, string $key): array => [
                'key' => $key,
                'phase' => $meta['phase'] ?? 1,
            ])
            ->values()
            ->all();

        return Inertia::render('Auth::WorkspaceHome', [
            'plannedModuleCount' => count($plannedModules),
            'activeModuleCount' => collect(config('modules.modules', []))
                ->filter(fn (array $meta): bool => (bool) ($meta['enabled'] ?? false))
                ->count(),
            'userStatus' => $request->user()?->status,
        ]);
    }
}
