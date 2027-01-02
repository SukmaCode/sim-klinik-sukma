<?php

namespace App\Modules\Laboratory\Contracts;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabTest;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LaboratoryOrderContract
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
        private readonly VisitGateway $visitGateway,
    ) {}

    /** @return list<array{id: string, test_code: string, name: string, specimen_type: ?string, default_unit: ?string, reference_range: ?string, default_price: float}> */
    public function activeTests(string $clinicId): array
    {
        return LabTest::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (LabTest $test): array => [
                'id' => $test->id,
                'test_code' => $test->test_code,
                'name' => $test->name,
                'specimen_type' => $test->specimen_type,
                'default_unit' => $test->default_unit,
                'reference_range' => $test->reference_range,
                'default_price' => (float) $test->default_price,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public function ordersForVisit(string $clinicId, string $visitId): array
    {
        return LabOrder::query()
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visitId)
            ->with([
                'orderer:id,name',
                'items.test:id,test_code,default_unit,reference_range',
                'items.sample:id,sample_code,specimen_type,status,rejection_reason',
                'items.result.validator:id,name',
                'items.result.versions',
            ])
            ->orderByDesc('ordered_at')
            ->get()
            ->map(fn (LabOrder $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'priority' => $order->priority,
                'ordered_by_name' => $order->orderer?->name ?? 'Dokter',
                'ordered_at' => $order->ordered_at?->toIso8601String(),
                'completed_at' => $order->completed_at?->toIso8601String(),
                'notes' => $order->notes,
                'has_final_result' => $order->items->contains(
                    fn (LabOrderItem $item): bool => $item->result !== null
                        && in_array($item->result->status, ['validated', 'corrected'], true),
                ),
                'items' => $order->items->map(function (LabOrderItem $item): array {
                    $result = $item->result;
                    $isFinal = $result !== null && in_array($result->status, ['validated', 'corrected'], true);

                    return [
                        'id' => $item->id,
                        'test_code' => $item->test?->test_code ?? '-',
                        'test_name' => $item->test_name_snapshot,
                        'status' => $item->status,
                        'price_snapshot' => (float) $item->price_snapshot,
                        'reference_range' => $item->test?->reference_range,
                        'sample' => $item->sample ? [
                            'sample_code' => $item->sample->sample_code,
                            'specimen_type' => $item->sample->specimen_type,
                            'status' => $item->sample->status,
                            'rejection_reason' => $item->sample->rejection_reason,
                        ] : null,
                        'result_status' => $result?->status,
                        'result' => $isFinal ? [
                            'status' => $result->status,
                            'result_text' => $result->result_text,
                            'result_numeric' => $result->result_numeric,
                            'result_unit' => $result->result_unit,
                            'reference_min' => $result->reference_min,
                            'reference_max' => $result->reference_max,
                            'qualitative_flag' => $result->qualitative_flag,
                            'interpretation' => $result->interpretation,
                            'validator_name' => $result->validator?->name,
                            'validated_at' => $result->validated_at?->toIso8601String(),
                            'version_count' => $result->versions->count(),
                        ] : null,
                    ];
                })->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{visit_id: string, priority?: string, notes?: ?string, test_ids: list<string>}  $data
     */
    public function createOrderForVisit(User $actor, array $data, ?Request $request = null): LabOrder
    {
        $visit = Visit::query()
            ->where('clinic_id', $actor->clinic_id)
            ->findOrFail($data['visit_id']);

        $testIds = array_values(array_unique($data['test_ids'] ?? []));
        if (count($testIds) === 0) {
            throw ValidationException::withMessages([
                'test_ids' => 'Pilih minimal satu pemeriksaan laboratorium.',
            ]);
        }

        return DB::transaction(function () use ($actor, $visit, $data, $testIds, $request): LabOrder {
            $tests = LabTest::query()
                ->where('clinic_id', $actor->clinic_id)
                ->where('is_active', true)
                ->whereIn('id', $testIds)
                ->get();

            if ($tests->count() !== count($testIds)) {
                throw ValidationException::withMessages([
                    'test_ids' => 'Sebagian pemeriksaan laboratorium tidak ditemukan atau tidak aktif.',
                ]);
            }

            $prefix = 'LAB-'.now()->format('Ymd').'-';
            $orderNumber = $this->numberGenerator->next('lab_orders', 'order_number', $actor->clinic_id, $prefix);

            $order = LabOrder::query()->create([
                'clinic_id' => $actor->clinic_id,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'order_number' => $orderNumber,
                'ordered_by' => $actor->id,
                'status' => 'ordered',
                'priority' => $data['priority'] ?? 'routine',
                'ordered_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($tests as $test) {
                LabOrderItem::query()->create([
                    'lab_order_id' => $order->id,
                    'lab_test_id' => $test->id,
                    'sample_id' => null,
                    'test_name_snapshot' => $test->name,
                    'price_snapshot' => round((float) $test->default_price, 0),
                    'status' => 'ordered',
                ]);
            }

            if ($visit->status === 'ready_to_close') {
                $this->visitGateway->transitionStatus(
                    $actor->clinic_id,
                    $visit->id,
                    'follow_up_required',
                    $actor,
                    "Order lab {$orderNumber} menunggu pemeriksaan laboratorium",
                );
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'laboratory',
                action: 'lab_order.created',
                recordType: 'lab_orders',
                recordId: $order->id,
                newValues: [
                    'order_number' => $orderNumber,
                    'visit_id' => $visit->id,
                    'priority' => $order->priority,
                    'test_count' => $tests->count(),
                ],
                request: $request,
            );

            return $order->load('items');
        });
    }
}
