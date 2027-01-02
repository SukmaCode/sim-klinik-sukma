<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Http\Requests\StoreUserRequest;
use App\Modules\Auth\Http\Requests\UpdateUserRequest;
use App\Modules\Auth\Models\Role;
use App\Modules\Auth\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $users = User::query()
            ->where('clinic_id', $clinicId)
            ->with('roles:id,name,slug')
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($nested) use ($like): void {
                    $nested->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when(in_array($status, ['active', 'inactive', 'suspended'], true), fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->get()
            ->map(function (User $user): array {
                $role = $user->primaryRole();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'status' => $user->status,
                    'mfa_enabled' => (bool) $user->mfa_enabled,
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                    'role' => $role ? [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug,
                    ] : null,
                ];
            })
            ->values();

        $roles = Role::query()
            ->where('clinic_id', $clinicId)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);

        return Inertia::render('Auth::UsersIndex', [
            'users' => $users,
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->userManagementService->createUser(
            actor: $request->user(),
            data: $request->validated(),
            request: $request,
        );

        return redirect()->route('auth.users.index')
            ->with('success', 'Akun pengguna berhasil dibuat dan peran telah ditetapkan.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->userManagementService->updateUser(
            actor: $request->user(),
            target: $user,
            data: $request->validated(),
            request: $request,
        );

        return redirect()->route('auth.users.index')
            ->with('success', 'Data akun dan peran pengguna berhasil diperbarui.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'inactive', 'suspended'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'status.required' => 'Status akun wajib dipilih.',
            'status.in' => 'Status akun tidak valid.',
        ]);

        $this->userManagementService->updateStatus(
            actor: $request->user(),
            target: $user,
            status: $validated['status'],
            reason: $validated['reason'] ?? null,
            request: $request,
        );

        $message = $validated['status'] === 'active'
            ? 'Akun pengguna berhasil diaktifkan kembali.'
            : 'Akun pengguna dinonaktifkan tanpa menghapus riwayat aktivitas.';

        return redirect()->route('auth.users.index')->with('success', $message);
    }

    public function resetMfa(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan reset MFA wajib diisi untuk keperluan audit.',
            'reason.min' => 'Alasan reset MFA minimal 5 karakter.',
        ]);

        $this->userManagementService->resetMfa(
            actor: $request->user(),
            target: $user,
            reason: (string) $validated['reason'],
            request: $request,
        );

        return redirect()->route('auth.users.index')
            ->with('success', "MFA untuk akun {$user->name} berhasil direset.");
    }
}
