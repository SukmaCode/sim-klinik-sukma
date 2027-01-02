<?php

namespace App\Modules\Laboratory\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabResult;
use App\Modules\Laboratory\Models\LabResultVersion;
use App\Modules\Laboratory\Models\LabSample;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LabWorkflowService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
        private readonly VisitGateway $visitGateway,
    ) {}

    /** @param array{specimen_type: string, status: string, rejection_reason?: ?string, item_ids?: list<string>} $data */
    public function recordSample(User $actor, LabOrder $order, array $data, ?Request $request = null): LabSample
    {
        $this->assertTenant($actor, $order->clinic_id);

        $status = (string) $data['status'];
        if (in_array($status, ['rejected', 'needs_recollection'], true) && trim((string) ($data['rejection_reason'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Alasan penolakan atau pengambilan ulang sampel wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($actor, $order, $data, $status, $request): LabSample {
            $lockedOrder = LabOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, ['validated', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'sample' => 'Sampel tidak dapat dicatat untuk order yang sudah divalidasi atau dibatalkan.',
                ]);
            }

            $prefix = 'SMP-'.now()->format('Ymd').'-';
            $sampleCode = $this->numberGenerator->next('lab_samples', 'sample_code', $actor->clinic_id, $prefix);

            $sample = LabSample::query()->create([
                'clinic_id' => $actor->clinic_id,
                'lab_order_id' => $lockedOrder->id,
                'sample_code' => $sampleCode,
                'specimen_type' => trim((string) $data['specimen_type']),
                'status' => $status,
                'collected_by' => $actor->id,
                'collected_at' => now(),
                'received_by' => $status === 'received' ? $actor->id : null,
                'received_at' => $status === 'received' ? now() : null,
                'rejection_reason' => in_array($status, ['rejected', 'needs_recollection'], true)
                    ? trim((string) ($data['rejection_reason'] ?? ''))
                    : null,
            ]);

            $itemQuery = LabOrderItem::query()
                ->where('lab_order_id', $lockedOrder->id)
                ->whereNotIn('status', ['validated', 'cancelled']);

            if (! empty($data['item_ids'])) {
                $itemQuery->whereIn('id', $data['item_ids']);
            }

            $itemStatus = match ($status) {
                'rejected' => 'rejected',
                'needs_recollection' => 'needs_recollection',
                default => 'sample_collected',
            };

            $itemQuery->update([
                'sample_id' => $sample->id,
                'status' => $itemStatus,
                'updated_at' => now(),
            ]);

            $this->recomputeOrderStatus($lockedOrder, $actor);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_sample.recorded',
                recordType: 'lab_samples',
                recordId: $sample->id,
                newValues: [
                    'sample_code' => $sampleCode,
                    'lab_order_id' => $lockedOrder->id,
                    'status' => $status,
                ],
                reason: $sample->rejection_reason,
                request: $request,
            );

            return $sample;
        });
    }

    public function cancelOrder(User $actor, LabOrder $order, string $reason, ?Request $request = null): LabOrder
    {
        $this->assertTenant($actor, $order->clinic_id);

        return DB::transaction(function () use ($actor, $order, $reason, $request): LabOrder {
            $lockedOrder = LabOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, ['validated', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Order lab yang sudah divalidasi atau dibatalkan tidak dapat dibatalkan kembali.',
                ]);
            }

            $itemIds = LabOrderItem::query()->where('lab_order_id', $lockedOrder->id)->pluck('id')->all();
            if (count($itemIds) > 0) {
                $hasPaidInvoice = DB::table('invoice_items')
                    ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                    ->where('invoice_items.source_type', 'lab_order_items')
                    ->whereIn('invoice_items.source_id', $itemIds)
                    ->whereIn('invoices.status', ['paid', 'partially_paid'])
                    ->exists();

                if ($hasPaidInvoice) {
                    throw ValidationException::withMessages([
                        'order' => 'Order lab tidak dapat dibatalkan karena sudah masuk pada tagihan yang telah dibayar.',
                    ]);
                }
            }

            $oldStatus = $lockedOrder->status;
            LabOrderItem::query()
                ->where('lab_order_id', $lockedOrder->id)
                ->whereNotIn('status', ['validated'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);

            $lockedOrder->forceFill([
                'status' => 'cancelled',
                'completed_at' => now(),
                'notes' => trim(($lockedOrder->notes ? $lockedOrder->notes.' | ' : '')."Dibatalkan: {$reason}"),
            ])->save();

            $this->maybeReadyVisitForClose($actor->clinic_id, $lockedOrder->visit_id, $actor);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_order.cancelled',
                recordType: 'lab_orders',
                recordId: $lockedOrder->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'cancelled'],
                reason: $reason,
                request: $request,
            );

            return $lockedOrder;
        });
    }

    /** @param array<string, mixed> $data */
    public function enterResult(User $actor, LabOrderItem $item, array $data, ?Request $request = null): LabResult
    {
        return DB::transaction(function () use ($actor, $item, $data, $request): LabResult {
            $lockedOrder = LabOrder::query()->whereKey($item->lab_order_id)->lockForUpdate()->firstOrFail();
            $this->assertTenant($actor, $lockedOrder->clinic_id);

            $lockedItem = LabOrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, ['cancelled', 'rejected'], true) || in_array($lockedItem->status, ['cancelled', 'rejected'], true)) {
                throw ValidationException::withMessages([
                    'result' => 'Hasil tidak dapat dimasukkan untuk pemeriksaan yang dibatalkan atau ditolak.',
                ]);
            }

            $refMin = $this->nullableFloat($data['reference_min'] ?? null);
            $refMax = $this->nullableFloat($data['reference_max'] ?? null);
            if ($refMin !== null && $refMax !== null && $refMax < $refMin) {
                throw ValidationException::withMessages([
                    'reference_max' => 'Nilai rujukan maksimum harus lebih besar atau sama dengan nilai minimum.',
                ]);
            }

            $existing = LabResult::query()->where('lab_order_item_id', $lockedItem->id)->lockForUpdate()->first();
            if ($existing && in_array($existing->status, ['validated', 'corrected'], true)) {
                throw ValidationException::withMessages([
                    'result' => 'Hasil sudah divalidasi. Gunakan fitur koreksi hasil berversi.',
                ]);
            }

            $payload = [
                'result_text' => $this->nullableString($data['result_text'] ?? null),
                'result_numeric' => $this->nullableFloat($data['result_numeric'] ?? null),
                'result_unit' => $this->nullableString($data['result_unit'] ?? null),
                'reference_min' => $refMin,
                'reference_max' => $refMax,
                'qualitative_flag' => $this->nullableString($data['qualitative_flag'] ?? null),
                'interpretation' => $this->nullableString($data['interpretation'] ?? null),
                'status' => 'draft',
                'entered_by' => $actor->id,
                'validated_by' => null,
                'entered_at' => now(),
                'validated_at' => null,
            ];

            if ($existing) {
                $existing->forceFill($payload)->save();
                $result = $existing;
            } else {
                $result = LabResult::query()->create([
                    'lab_order_item_id' => $lockedItem->id,
                    ...$payload,
                ]);
            }

            $lockedItem->forceFill(['status' => 'processing'])->save();
            if (in_array($lockedOrder->status, ['ordered', 'sample_collected', 'needs_recollection'], true)) {
                $lockedOrder->forceFill(['status' => 'processing'])->save();
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_result.entered',
                recordType: 'lab_results',
                recordId: $result->id,
                newValues: ['lab_order_item_id' => $lockedItem->id, 'status' => 'draft'],
                request: $request,
            );

            return $result;
        });
    }

    public function validateResult(User $actor, LabResult $result, ?Request $request = null): LabResult
    {
        return DB::transaction(function () use ($actor, $result, $request): LabResult {
            $lockedResult = LabResult::query()->whereKey($result->id)->lockForUpdate()->firstOrFail();
            $lockedItem = LabOrderItem::query()->whereKey($lockedResult->lab_order_item_id)->lockForUpdate()->firstOrFail();
            $lockedOrder = LabOrder::query()->whereKey($lockedItem->lab_order_id)->lockForUpdate()->firstOrFail();

            $this->assertTenant($actor, $lockedOrder->clinic_id);

            if ($lockedResult->status !== 'draft') {
                throw ValidationException::withMessages([
                    'result' => 'Hanya hasil berstatus draft yang dapat divalidasi.',
                ]);
            }

            $lockedResult->forceFill([
                'status' => 'validated',
                'validated_by' => $actor->id,
                'validated_at' => now(),
            ])->save();

            $lockedItem->forceFill(['status' => 'validated'])->save();
            $this->recomputeOrderStatus($lockedOrder, $actor);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_result.validated',
                recordType: 'lab_results',
                recordId: $lockedResult->id,
                oldValues: ['status' => 'draft'],
                newValues: ['status' => 'validated', 'validated_by' => $actor->id],
                request: $request,
            );

            return $lockedResult;
        });
    }

    /** @param array<string, mixed> $data */
    public function correctValidatedResult(User $actor, LabResult $result, array $data, ?Request $request = null): LabResultVersion
    {
        return DB::transaction(function () use ($actor, $result, $data, $request): LabResultVersion {
            $lockedResult = LabResult::query()->whereKey($result->id)->lockForUpdate()->firstOrFail();
            $lockedItem = LabOrderItem::query()->whereKey($lockedResult->lab_order_item_id)->lockForUpdate()->firstOrFail();
            $lockedOrder = LabOrder::query()->whereKey($lockedItem->lab_order_id)->lockForUpdate()->firstOrFail();

            $this->assertTenant($actor, $lockedOrder->clinic_id);

            if ($lockedResult->status === 'draft') {
                throw ValidationException::withMessages([
                    'result' => 'Hasil draft dapat diperbarui langsung tanpa membuat versi koreksi.',
                ]);
            }

            $refMin = array_key_exists('reference_min', $data) ? $this->nullableFloat($data['reference_min']) : $lockedResult->reference_min;
            $refMax = array_key_exists('reference_max', $data) ? $this->nullableFloat($data['reference_max']) : $lockedResult->reference_max;
            if ($refMin !== null && $refMax !== null && $refMax < $refMin) {
                throw ValidationException::withMessages([
                    'reference_max' => 'Nilai rujukan maksimum harus lebih besar atau sama dengan nilai minimum.',
                ]);
            }

            $previousSnapshot = $this->resultSnapshot($lockedResult);

            $correctedSnapshot = [
                'result_text' => array_key_exists('result_text', $data) ? $this->nullableString($data['result_text']) : $previousSnapshot['result_text'],
                'result_numeric' => array_key_exists('result_numeric', $data) ? $this->nullableFloat($data['result_numeric']) : $previousSnapshot['result_numeric'],
                'result_unit' => array_key_exists('result_unit', $data) ? $this->nullableString($data['result_unit']) : $previousSnapshot['result_unit'],
                'reference_min' => $refMin,
                'reference_max' => $refMax,
                'qualitative_flag' => array_key_exists('qualitative_flag', $data) ? $this->nullableString($data['qualitative_flag']) : $previousSnapshot['qualitative_flag'],
                'interpretation' => array_key_exists('interpretation', $data) ? $this->nullableString($data['interpretation']) : $previousSnapshot['interpretation'],
            ];

            $maxVersion = (int) LabResultVersion::query()
                ->where('lab_result_id', $lockedResult->id)
                ->max('version_number');
            $nextVersion = max(1, $maxVersion) + 1;

            $version = LabResultVersion::query()->create([
                'lab_result_id' => $lockedResult->id,
                'version_number' => $nextVersion,
                'previous_result' => $previousSnapshot,
                'corrected_result' => $correctedSnapshot,
                'correction_reason' => (string) $data['correction_reason'],
                'corrected_by' => $actor->id,
                'corrected_at' => now(),
            ]);

            $lockedResult->forceFill([
                ...$correctedSnapshot,
                'status' => 'corrected',
                'validated_by' => $actor->id,
                'validated_at' => now(),
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_result.corrected',
                recordType: 'lab_results',
                recordId: $lockedResult->id,
                oldValues: $previousSnapshot,
                newValues: ['version_number' => $nextVersion, ...$correctedSnapshot],
                reason: (string) $data['correction_reason'],
                request: $request,
            );

            return $version;
        });
    }

    private function recomputeOrderStatus(LabOrder $order, User $actor): void
    {
        $items = LabOrderItem::query()->where('lab_order_id', $order->id)->get();
        if ($items->isEmpty()) {
            return;
        }

        $statuses = $items->pluck('status');
        $allTerminal = $statuses->every(fn (string $s): bool => in_array($s, ['validated', 'cancelled', 'rejected'], true));

        if ($allTerminal) {
            $hasValidated = $statuses->contains('validated');
            $hasRejected = $statuses->contains('rejected');
            $nextOrderStatus = $hasValidated ? 'validated' : ($hasRejected ? 'rejected' : 'cancelled');

            $order->forceFill([
                'status' => $nextOrderStatus,
                'completed_at' => now(),
            ])->save();

            $this->maybeReadyVisitForClose($order->clinic_id, $order->visit_id, $actor);

            return;
        }

        if ($statuses->contains('processing')) {
            $order->forceFill(['status' => 'processing'])->save();
        } elseif ($statuses->contains('needs_recollection')) {
            $order->forceFill(['status' => 'needs_recollection'])->save();
        } elseif ($statuses->contains('sample_collected')) {
            $order->forceFill(['status' => 'sample_collected'])->save();
        }
    }

    private function maybeReadyVisitForClose(string $clinicId, string $visitId, User $actor): void
    {
        $hasPendingLab = DB::table('lab_orders')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visitId)
            ->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection'])
            ->exists();

        $hasPendingRx = DB::table('prescriptions')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visitId)
            ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
            ->exists();

        $hasSignedDoctorNote = DB::table('medical_records')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visitId)
            ->where('record_type', 'doctor_note')
            ->where('status', 'signed')
            ->exists();

        $visitStatus = DB::table('visits')->where('id', $visitId)->value('status');
        if (! $hasPendingLab && ! $hasPendingRx && $hasSignedDoctorNote && $visitStatus === 'follow_up_required') {
            $this->visitGateway->transitionStatus(
                $clinicId,
                $visitId,
                'ready_to_close',
                $actor,
                'Seluruh pemeriksaan laboratorium dan resep obat telah tuntas',
            );
        }
    }

    /** @return array<string, mixed> */
    private function resultSnapshot(LabResult $result): array
    {
        return [
            'result_text' => $result->result_text,
            'result_numeric' => $result->result_numeric,
            'result_unit' => $result->result_unit,
            'reference_min' => $result->reference_min,
            'reference_max' => $result->reference_max,
            'qualitative_flag' => $result->qualitative_flag,
            'interpretation' => $result->interpretation,
        ];
    }

    private function assertTenant(User $actor, string $clinicId): void
    {
        if ($actor->clinic_id !== $clinicId) {
            abort(403, 'Data laboratorium berada di luar cakupan klinik Anda.');
        }
    }

    private function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
