<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function create(Request $request): Response
    {
        return Inertia::render('Auth::Login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->ensureIsNotRateLimited();

        try {
            $user = $this->authService->authenticateCredentials(
                identifier: $request->string('identifier')->toString(),
                password: $request->string('password')->toString(),
                request: $request,
            );
        } catch (ValidationException $e) {
            $request->hitRateLimiter();
            throw $e;
        }

        $request->clearRateLimiter();
        $request->session()->regenerate();

        if ($user->mfa_enabled && ! empty($user->mfa_secret_encrypted)) {
            $request->session()->put('mfa.pending', [
                'user_id' => $user->id,
                'remember' => $request->boolean('remember'),
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('login.mfa.show');
        }

        $this->authService->completeLogin(
            user: $user,
            remember: $request->boolean('remember'),
            request: $request,
            authMethod: 'password',
        );

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->authService->logout($request);

        return redirect()->route('login');
    }
}
