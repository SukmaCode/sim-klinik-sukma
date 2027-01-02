<?php

namespace App\Modules\Laboratory\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Laboratory\Models\LabTest;
use Illuminate\Http\Request;

class LabMasterService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function createTest(User $actor, array $data, ?Request $request = null): LabTest
    {
        $test = LabTest::query()->create([
            'clinic_id' => $actor->clinic_id,
            'test_code' => strtoupper(trim((string) $data['test_code'])),
            'name' => trim((string) $data['name']),
            'specimen_type' => $data['specimen_type'] ?? null,
            'default_unit' => $data['default_unit'] ?? null,
            'reference_range' => $data['reference_range'] ?? null,
            'default_price' => round((float) ($data['default_price'] ?? 0), 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'laboratory',
            action: 'lab_test.created',
            recordType: 'lab_tests',
            recordId: $test->id,
            newValues: [
                'test_code' => $test->test_code,
                'name' => $test->name,
                'default_price' => $test->default_price,
            ],
            request: $request,
        );

        return $test;
    }

    /** @param array<string, mixed> $data */
    public function updateTest(User $actor, LabTest $test, array $data, ?Request $request = null): LabTest
    {
        if ($test->clinic_id !== $actor->clinic_id) {
            abort(403, 'Jenis pemeriksaan berada di luar cakupan klinik Anda.');
        }

        $oldValues = [
            'name' => $test->name,
            'specimen_type' => $test->specimen_type,
            'default_unit' => $test->default_unit,
            'reference_range' => $test->reference_range,
            'default_price' => $test->default_price,
            'is_active' => $test->is_active,
        ];

        $test->forceFill([
            'name' => trim((string) $data['name']),
            'specimen_type' => $data['specimen_type'] ?? null,
            'default_unit' => $data['default_unit'] ?? null,
            'reference_range' => $data['reference_range'] ?? null,
            'default_price' => round((float) ($data['default_price'] ?? $test->default_price), 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $test->is_active,
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'laboratory',
            action: 'lab_test.updated',
            recordType: 'lab_tests',
            recordId: $test->id,
            oldValues: $oldValues,
            newValues: [
                'name' => $test->name,
                'default_price' => $test->default_price,
                'is_active' => $test->is_active,
            ],
            request: $request,
        );

        return $test;
    }
}
