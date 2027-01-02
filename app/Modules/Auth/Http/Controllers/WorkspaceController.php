<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Contracts\RoleDashboardQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly RoleDashboardQuery $dashboardQuery,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Auth::WorkspaceHome', [
            'dashboard' => $this->dashboardQuery->forUser($user),
            'activeModuleCount' => collect(config('modules.modules', []))
                ->filter(fn (array $meta): bool => (bool) ($meta['enabled'] ?? false))
                ->count(),
            'userStatus' => $user?->status,
        ]);
    }
}
