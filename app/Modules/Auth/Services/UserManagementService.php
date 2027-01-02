<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function createUser(User $actor, array $data, Request $request): User
    {
        $role = $this->resolveClinicRole($actor->clinic_id, (string) $data['role_id']);

        return DB::transaction(function () use ($actor, $data, $role, $request): User {
            $user = User::query()->create([
                'clinic_id' => $actor->clinic_id,
                'name' => $data['name'],
                'username' => $this->nullableString($data['username'] ?? null),
                'email' => $this->nullableString($data['email'] ?? null),
                'phone' => $this->nullableString($data['phone'] ?? null),
                'password' => Hash::make((string) $data['password']),
                'status' => 'active',
            ]);

            $this->assignSingleRole($user, $role, $actor);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'auth',
                action: 'user.created',
                recordType: 'users',
                recordId: $user->id,
                newValues: [
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'status' => $user->status,
                    'role' => $role->slug,
                    'password' => $data['password'],
                ],
                request: $request,
            );

            return $user->load('roles');
        });
    }

    /** @param array<string, mixed> $data */
    public function updateUser(User $actor, User $target, array $data, Request $request): User
    {
        $this->assertSameClinic($actor, $target);
        $role = $this->resolveClinicRole($actor->clinic_id, (string) $data['role_id']);

        return DB::transaction(function () use ($actor, $target, $data, $role, $request): User {
            $previousRole = $target->primaryRole();
            $oldValues = [
                'name' => $target->name,
                'username' => $target->username,
                'email' => $target->email,
                'phone' => $target->phone,
                'role' => $previousRole?->slug,
            ];

            $payload = [
                'name' => $data['name'],
                'username' => $this->nullableString($data['username'] ?? null),
                'email' => $this->nullableString($data['email'] ?? null),
                'phone' => $this->nullableString($data['phone'] ?? null),
            ];

            if (! empty($data['password'])) {
                $payload['password'] = Hash::make((string) $data['password']);
            }

            $target->fill($payload)->save();
            $this->assignSingleRole($target, $role, $actor);

            $action = ($previousRole?->id !== $role->id) ? 'user.role_changed' : 'user.updated';

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'auth',
                action: $action,
                recordType: 'users',
                recordId: $target->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $target->name,
                    'username' => $target->username,
                    'email' => $target->email,
                    'phone' => $target->phone,
                    'role' => $role->slug,
                    ...(! empty($data['password']) ? ['password' => $data['password']] : []),
                ],
                request: $request,
            );

            return $target->fresh(['roles']);
        });
    }

    public function updateStatus(User $actor, User $target, string $status, ?string $reason, Request $request): User
    {
        $this->assertSameClinic($actor, $target);

        if ($actor->id === $target->id && $status !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.',
            ]);
        }

        return DB::transaction(function () use ($actor, $target, $status, $reason, $request): User {
            $oldStatus = $target->status;
            $target->forceFill(['status' => $status])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'auth',
                action: 'user.status_changed',
                recordType: 'users',
                recordId: $target->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $status],
                reason: $reason,
                request: $request,
            );

            return $target->fresh(['roles']);
        });
    }

    public function resetMfa(User $actor, User $target, string $reason, Request $request): User
    {
        $this->assertSameClinic($actor, $target);

        return DB::transaction(function () use ($actor, $target, $reason, $request): User {
            $wasEnabled = (bool) $target->mfa_enabled;

            $target->forceFill([
                'mfa_enabled' => false,
                'mfa_secret_encrypted' => null,
                'mfa_recovery_codes_encrypted' => null,
                'mfa_confirmed_at' => null,
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'auth',
                action: 'user.mfa_reset',
                recordType: 'users',
                recordId: $target->id,
                oldValues: ['mfa_enabled' => $wasEnabled],
                newValues: ['mfa_enabled' => false],
                reason: $reason,
                request: $request,
            );

            return $target->fresh(['roles']);
        });
    }

    /**
     * Keputusan owner: untuk saat ini 1 pengguna hanya boleh memiliki tepat 1 peran.
     */
    private function assignSingleRole(User $user, Role $role, User $actor): void
    {
        DB::table('user_roles')->where('user_id', $user->id)->delete();

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'clinic_id' => $user->clinic_id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $actor->id,
            'assigned_at' => now(),
        ]);

        $user->flushPermissionCache();
    }

    private function resolveClinicRole(string $clinicId, string $roleId): Role
    {
        $role = Role::query()
            ->where('clinic_id', $clinicId)
            ->where('id', $roleId)
            ->first();

        if (! $role) {
            throw ValidationException::withMessages([
                'role_id' => 'Peran yang dipilih tidak valid untuk klinik ini.',
            ]);
        }

        return $role;
    }

    private function assertSameClinic(User $actor, User $target): void
    {
        if ($actor->clinic_id !== $target->clinic_id) {
            abort(403, 'Pengguna berada di luar cakupan klinik Anda.');
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
