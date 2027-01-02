<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Support\ClinicContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly ClinicContext $clinicContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @throws ValidationException */
    public function attemptLogin(string $identifier, string $password, bool $remember, Request $request): User
    {
        $user = $this->authenticateCredentials($identifier, $password, $request);
        $this->completeLogin($user, $remember, $request, 'password');

        return $user;
    }

    /** @throws ValidationException */
    public function authenticateCredentials(string $identifier, string $password, Request $request): User
    {
        $normalized = trim($identifier);
        $clinicId = $this->clinicContext->currentClinicId($request);

        $user = User::query()
            ->when($clinicId, fn ($query) => $query->where('clinic_id', $clinicId))
            ->where(function ($query) use ($normalized): void {
                $query->where('email', $normalized)
                    ->orWhere('username', $normalized);
            })
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            if ($clinicId) {
                $this->auditLogger->logAccess(
                    clinicId: $clinicId,
                    userId: $user?->id,
                    module: 'auth',
                    action: 'login',
                    granted: false,
                    denialReason: 'Kredensial tidak cocok.',
                    request: $request,
                );
            }

            throw ValidationException::withMessages([
                'identifier' => 'Nama pengguna/email atau kata sandi tidak sesuai.',
            ]);
        }

        if (! $user->isActive()) {
            $this->auditLogger->logAccess(
                clinicId: $user->clinic_id,
                userId: $user->id,
                module: 'auth',
                action: 'login',
                granted: false,
                denialReason: "Status akun: {$user->status}.",
                request: $request,
            );

            throw ValidationException::withMessages([
                'identifier' => 'Akun Anda sedang dinonaktifkan atau ditangguhkan. Hubungi Admin Klinik.',
            ]);
        }

        return $user;
    }

    public function completeLogin(User $user, bool $remember, Request $request, string $authMethod = 'password'): void
    {
        Auth::guard('web')->login($user, $remember);
        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditLogger->logActivity(
            clinicId: $user->clinic_id,
            actorUserId: $user->id,
            module: 'auth',
            action: 'user.logged_in',
            recordType: 'users',
            recordId: $user->id,
            newValues: [
                'username' => $user->username,
                'email' => $user->email,
                'auth_method' => $authMethod,
            ],
            request: $request,
        );
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        if ($user) {
            $this->auditLogger->logActivity(
                clinicId: $user->clinic_id,
                actorUserId: $user->id,
                module: 'auth',
                action: 'user.logged_out',
                recordType: 'users',
                recordId: $user->id,
                request: $request,
            );
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
