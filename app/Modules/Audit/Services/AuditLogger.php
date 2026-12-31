<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AccessLog;
use App\Modules\Audit\Models\ActivityLog;
use Illuminate\Http\Request;

class AuditLogger
{
    /** @var list<string> */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
        'api_key',
        'secret',
        'token',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function logActivity(
        string $clinicId,
        ?string $actorUserId,
        string $module,
        string $action,
        ?string $recordType = null,
        ?string $recordId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        string $actorType = 'user',
        ?Request $request = null,
    ): ActivityLog {
        $req = $request ?? request();

        return ActivityLog::query()->create([
            'clinic_id' => $clinicId,
            'actor_user_id' => $actorUserId,
            'actor_type' => $actorType,
            'module' => $module,
            'action' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'old_values' => $oldValues !== null ? $this->redact($oldValues) : null,
            'new_values' => $newValues !== null ? $this->redact($newValues) : null,
            'reason' => $reason,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
        ]);
    }

    public function logAccess(
        string $clinicId,
        ?string $userId,
        string $module,
        string $action,
        bool $granted,
        ?string $denialReason = null,
        ?string $recordType = null,
        ?string $recordId = null,
        ?Request $request = null,
    ): AccessLog {
        $req = $request ?? request();

        return AccessLog::query()->create([
            'clinic_id' => $clinicId,
            'user_id' => $userId,
            'accessed_module' => $module,
            'action' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'access_granted' => $granted,
            'denial_reason' => $denialReason,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function redact(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->redact($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
