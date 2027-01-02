<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MfaSettingsController extends Controller
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $setupSecret = $request->session()->get('mfa.setup_secret');
        $accountLabel = $user->username ?: ($user->email ?: $user->name);
        $issuer = (string) config('app.name', 'SIM Klinik');

        $recoveryCodesRemaining = 0;
        if ($user->mfa_enabled && ! empty($user->mfa_recovery_codes_encrypted)) {
            try {
                $decoded = json_decode(Crypt::decryptString($user->mfa_recovery_codes_encrypted), true);
                $recoveryCodesRemaining = is_array($decoded) ? count($decoded) : 0;
            } catch (Throwable) {
                $recoveryCodesRemaining = 0;
            }
        }

        return Inertia::render('Auth::MfaSettings', [
            'mfaEnabled' => (bool) $user->mfa_enabled,
            'mfaConfirmedAt' => $user->mfa_confirmed_at?->toIso8601String(),
            'recoveryCodesRemaining' => $recoveryCodesRemaining,
            'pendingSetup' => is_string($setupSecret) && $setupSecret !== '' ? [
                'secret' => $setupSecret,
                'otpauth_uri' => $this->totpService->provisioningUri($issuer, $accountLabel, $setupSecret),
            ] : null,
            'newRecoveryCodes' => $request->session()->get('mfa_recovery_codes'),
        ]);
    }

    public function beginSetup(Request $request): RedirectResponse
    {
        $secret = $this->totpService->generateSecret();
        $request->session()->put('mfa.setup_secret', $secret);

        return redirect()->route('mfa.edit')
            ->with('success', 'Kunci autentikator baru telah dibuat. Masukkan ke aplikasi autentikator lalu konfirmasi dengan kode 6 digit.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ], [
            'code.required' => 'Masukkan kode 6 digit dari aplikasi autentikator Anda.',
        ]);

        $secret = $request->session()->get('mfa.setup_secret');
        if (! is_string($secret) || $secret === '') {
            throw ValidationException::withMessages([
                'code' => 'Sesi penyiapan MFA tidak ditemukan. Mulai ulang pendaftaran MFA.',
            ]);
        }

        if (! $this->totpService->verifyCode($secret, (string) $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'Kode 6 digit tidak sesuai atau sudah kedaluwarsa. Pastikan jam perangkat akurat.',
            ]);
        }

        $user = $request->user();
        $plainRecoveryCodes = $this->totpService->generateRecoveryCodes(8);
        $hashedRecoveryCodes = $this->totpService->hashRecoveryCodes($plainRecoveryCodes);

        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Crypt::encryptString($secret),
            'mfa_recovery_codes_encrypted' => Crypt::encryptString(json_encode($hashedRecoveryCodes)),
            'mfa_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('mfa.setup_secret');

        $this->auditLogger->logActivity(
            clinicId: $user->clinic_id,
            actorUserId: $user->id,
            module: 'auth',
            action: 'user.mfa_enabled',
            recordType: 'users',
            recordId: $user->id,
            newValues: ['mfa_enabled' => true, 'recovery_codes_count' => count($plainRecoveryCodes)],
            request: $request,
        );

        return redirect()->route('mfa.edit')
            ->with('success', 'MFA berhasil diaktifkan. Simpan kode pemulihan di bawah ini di tempat yang aman.')
            ->with('mfa_recovery_codes', $plainRecoveryCodes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.required' => 'Masukkan kata sandi saat ini untuk menonaktifkan MFA.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret_encrypted' => null,
            'mfa_recovery_codes_encrypted' => null,
            'mfa_confirmed_at' => null,
        ])->save();

        $request->session()->forget('mfa.setup_secret');

        $this->auditLogger->logActivity(
            clinicId: $user->clinic_id,
            actorUserId: $user->id,
            module: 'auth',
            action: 'user.mfa_disabled',
            recordType: 'users',
            recordId: $user->id,
            newValues: ['mfa_enabled' => false],
            request: $request,
        );

        return redirect()->route('mfa.edit')
            ->with('success', 'MFA telah dinonaktifkan untuk akun Anda.');
    }
}
