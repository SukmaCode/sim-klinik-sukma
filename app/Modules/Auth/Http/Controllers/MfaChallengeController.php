<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MfaChallengeController extends Controller
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly AuthService $authService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $resolved = $this->resolvePendingUser($request);
        if (! $resolved) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login')
                ->with('status', 'Sesi verifikasi MFA telah kedaluwarsa. Silakan masuk kembali.');
        }

        $user = $resolved['user'];

        return Inertia::render('Auth::MfaChallenge', [
            'accountHint' => $user->username ?: ($user->email ?: $user->name),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $resolved = $this->resolvePendingUser($request);
        if (! $resolved) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login')
                ->with('status', 'Sesi verifikasi MFA telah kedaluwarsa. Silakan masuk kembali.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'mode' => ['nullable', 'string', 'in:totp,recovery'],
        ], [
            'code.required' => 'Masukkan kode autentikator atau kode pemulihan.',
        ]);

        $user = $resolved['user'];
        $pending = $resolved['pending'];
        $throttleKey = 'mfa-verify:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'code' => "Terlalu banyak percobaan verifikasi MFA. Coba kembali dalam {$seconds} detik.",
            ]);
        }

        $code = trim((string) $validated['code']);
        $mode = (string) ($validated['mode'] ?? 'totp');
        $verified = false;
        $usedRecovery = false;

        if ($mode === 'totp' && ! empty($user->mfa_secret_encrypted)) {
            try {
                $secret = Crypt::decryptString($user->mfa_secret_encrypted);
                $verified = $this->totpService->verifyCode($secret, $code);
            } catch (Throwable) {
                $verified = false;
            }
        }

        if (! $verified && ! empty($user->mfa_recovery_codes_encrypted)) {
            try {
                $storedHashes = json_decode(Crypt::decryptString($user->mfa_recovery_codes_encrypted), true);
                if (is_array($storedHashes)) {
                    $remaining = $this->totpService->consumeRecoveryCode($storedHashes, $code);
                    if ($remaining !== null) {
                        $verified = true;
                        $usedRecovery = true;
                        $user->forceFill([
                            'mfa_recovery_codes_encrypted' => Crypt::encryptString(json_encode($remaining)),
                        ])->save();

                        $this->auditLogger->logActivity(
                            clinicId: $user->clinic_id,
                            actorUserId: $user->id,
                            module: 'auth',
                            action: 'user.mfa_recovery_used',
                            recordType: 'users',
                            recordId: $user->id,
                            newValues: ['remaining_recovery_codes' => count($remaining)],
                            request: $request,
                        );
                    }
                }
            } catch (Throwable) {
                $verified = false;
            }
        }

        if (! $verified) {
            RateLimiter::hit($throttleKey, 60);
            $this->auditLogger->logAccess(
                clinicId: $user->clinic_id,
                userId: $user->id,
                module: 'auth',
                action: 'mfa_verify',
                granted: false,
                denialReason: 'Kode MFA atau kode pemulihan tidak sesuai.',
                request: $request,
            );

            throw ValidationException::withMessages([
                'code' => 'Kode autentikator atau kode pemulihan tidak valid.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget('mfa.pending');
        $request->session()->regenerate();

        $this->authService->completeLogin(
            user: $user,
            remember: (bool) ($pending['remember'] ?? false),
            request: $request,
            authMethod: $usedRecovery ? 'password+recovery_code' : 'password+totp',
        );

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('mfa.pending');

        return redirect()->route('login');
    }

    /** @return array{user: User, pending: array<string, mixed>}|null */
    private function resolvePendingUser(Request $request): ?array
    {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending) || empty($pending['user_id']) || empty($pending['expires_at'])) {
            return null;
        }

        if (now()->timestamp > (int) $pending['expires_at']) {
            return null;
        }

        $user = User::query()->find($pending['user_id']);
        if (! $user || ! $user->isActive() || ! $user->mfa_enabled || empty($user->mfa_secret_encrypted)) {
            return null;
        }

        return ['user' => $user, 'pending' => $pending];
    }
}
