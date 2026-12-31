<?php

namespace App\Http\Middleware;

use App\Modules\Audit\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Silakan masuk terlebih dahulu.');
        }

        if (! $user->isActive()) {
            $this->auditLogger->logAccess(
                clinicId: $user->clinic_id,
                userId: $user->id,
                module: strtok($permission, '.') ?: 'system',
                action: $permission,
                granted: false,
                denialReason: 'Akun pengguna tidak aktif.',
            );

            abort(403, 'Akun Anda sedang dinonaktifkan.');
        }

        if (! $user->hasPermission($permission)) {
            $this->auditLogger->logAccess(
                clinicId: $user->clinic_id,
                userId: $user->id,
                module: strtok($permission, '.') ?: 'system',
                action: $permission,
                granted: false,
                denialReason: 'Peran tidak memiliki izin yang diperlukan.',
            );

            abort(403, 'Anda tidak memiliki izin untuk mengakses tindakan ini.');
        }

        return $next($request);
    }
}
