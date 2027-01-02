<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Modules\Laboratory\Contracts\LaboratoryOrderContract;
use App\Modules\Laboratory\Http\Requests\CorrectLabResultRequest;
use App\Modules\Laboratory\Http\Requests\RecordLabSampleRequest;
use App\Modules\Laboratory\Http\Requests\SaveLabResultRequest;
use App\Modules\Laboratory\Http\Requests\StoreLabOrderRequest;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabResult;
use App\Modules\Laboratory\Services\LabWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LabOrderController extends Controller
{
    public function __construct(
        private readonly LaboratoryOrderContract $orderContract,
        private readonly LabWorkflowService $workflowService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $clinicId = $user->clinic_id;
        $statusFilter = (string) $request->query('status', 'active');
        $priorityFilter = (string) $request->query('priority', 'all');
        $selectedId = (string) $request->query('order_id', '');

        $orders = LabOrder::query()
            ->where('clinic_id', $clinicId)
            ->when($statusFilter === 'active', fn ($q) => $q->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection']))
            ->when($statusFilter === 'done', fn ($q) => $q->whereIn('status', ['validated', 'cancelled', 'rejected']))
            ->when(in_array($priorityFilter, ['routine', 'urgent'], true), fn ($q) => $q->where('priority', $priorityFilter))
            ->with([
                'orderer:id,name',
                'samples.collector:id,name',
                'items.test:id,test_code,specimen_type,default_unit,reference_range',
                'items.sample:id,sample_code,specimen_type,status,rejection_reason',
                'items.result.enterer:id,name',
                'items.result.validator:id,name',
                'items.result.versions.corrector:id,name',
            ])
            ->orderByRaw("CASE WHEN priority = 'urgent' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('ordered_at')
            ->limit(100)
            ->get();

        $patientIds = $orders->pluck('patient_id')->unique()->values()->all();
        $visitIds = $orders->pluck('visit_id')->unique()->values()->all();

        $patientsMap = count($patientIds) > 0
            ? DB::table('patients')->whereIn('id', $patientIds)->get(['id', 'patient_number', 'full_name'])->keyBy('id')
            : collect();

        $visitsMap = count($visitIds) > 0
            ? DB::table('visits')->whereIn('id', $visitIds)->get(['id', 'visit_number', 'status'])->keyBy('id')
            : collect();

        $queueRows = $orders->map(function (LabOrder $order) use ($patientsMap, $visitsMap): array {
            $patient = $patientsMap->get($order->patient_id);
            $visit = $visitsMap->get($order->visit_id);

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'visit_id' => $order->visit_id,
                'visit_number' => $visit?->visit_number ?? '-',
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'ordered_by_name' => $order->orderer?->name ?? 'Dokter',
                'status' => $order->status,
                'priority' => $order->priority,
                'ordered_at' => $order->ordered_at?->toIso8601String(),
                'item_count' => $order->items->count(),
            ];
        })->values();

        $selected = $selectedId !== ''
            ? $orders->firstWhere('id', $selectedId)
            : $orders->first();

        $selectedDetail = null;
        if ($selected) {
            $patient = $patientsMap->get($selected->patient_id);
            $visit = $visitsMap->get($selected->visit_id);

            $selectedDetail = [
                'id' => $selected->id,
                'order_number' => $selected->order_number,
                'visit_id' => $selected->visit_id,
                'visit_number' => $visit?->visit_number ?? '-',
                'patient_name' => $patient?->full_name ?? 'Pasien',
                'patient_number' => $patient?->patient_number ?? '-',
                'ordered_by_name' => $selected->orderer?->name ?? 'Dokter',
                'status' => $selected->status,
                'priority' => $selected->priority,
                'ordered_at' => $selected->ordered_at?->toIso8601String(),
                'completed_at' => $selected->completed_at?->toIso8601String(),
                'notes' => $selected->notes,
                'has_final_result' => $selected->items->contains(
                    fn (LabOrderItem $item): bool => $item->result !== null
                        && in_array($item->result->status, ['validated', 'corrected'], true),
                ),
                'samples' => $selected->samples->map(fn ($sample): array => [
                    'id' => $sample->id,
                    'sample_code' => $sample->sample_code,
                    'specimen_type' => $sample->specimen_type,
                    'status' => $sample->status,
                    'rejection_reason' => $sample->rejection_reason,
                    'collector_name' => $sample->collector?->name ?? 'Petugas',
                    'collected_at' => $sample->collected_at?->toIso8601String(),
                ])->values()->all(),
                'items' => $selected->items->map(function (LabOrderItem $item): array {
                    $result = $item->result;

                    return [
                        'id' => $item->id,
                        'test_code' => $item->test?->test_code ?? '-',
                        'test_name' => $item->test_name_snapshot,
                        'specimen_type' => $item->test?->specimen_type,
                        'default_unit' => $item->test?->default_unit,
                        'reference_range' => $item->test?->reference_range,
                        'price_snapshot' => (float) $item->price_snapshot,
                        'status' => $item->status,
                        'sample' => $item->sample ? [
                            'sample_code' => $item->sample->sample_code,
                            'status' => $item->sample->status,
                            'rejection_reason' => $item->sample->rejection_reason,
                        ] : null,
                        'result' => $result ? [
                            'id' => $result->id,
                            'result_text' => $result->result_text,
                            'result_numeric' => $result->result_numeric,
                            'result_unit' => $result->result_unit,
                            'reference_min' => $result->reference_min,
                            'reference_max' => $result->reference_max,
                            'qualitative_flag' => $result->qualitative_flag,
                            'interpretation' => $result->interpretation,
                            'status' => $result->status,
                            'enterer_name' => $result->enterer?->name ?? 'Petugas',
                            'validator_name' => $result->validator?->name,
                            'entered_at' => $result->entered_at?->toIso8601String(),
                            'validated_at' => $result->validated_at?->toIso8601String(),
                            'versions' => $result->versions->map(fn ($ver): array => [
                                'id' => $ver->id,
                                'version_number' => $ver->version_number,
                                'previous_result' => $ver->previous_result,
                                'corrected_result' => $ver->corrected_result,
                                'correction_reason' => $ver->correction_reason,
                                'corrector_name' => $ver->corrector?->name ?? 'Petugas',
                                'corrected_at' => $ver->corrected_at?->toIso8601String(),
                            ])->values()->all(),
                        ] : null,
                    ];
                })->values()->all(),
            ];
        }

        return Inertia::render('Laboratory::LabWorklist', [
            'statusFilter' => $statusFilter,
            'priorityFilter' => $priorityFilter,
            'orders' => $queueRows,
            'selected' => $selectedDetail,
            'permissions' => [
                'canEnter' => $user->hasPermission('lab_results.enter'),
                'canValidate' => $user->hasPermission('lab_results.validate'),
                'canCancel' => $user->hasPermission('lab_orders.create') || $user->hasPermission('lab_results.validate'),
                'canManageTests' => $user->hasPermission('lab_results.validate') || $user->hasPermission('system.settings.manage'),
            ],
        ]);
    }

    public function storeOrder(StoreLabOrderRequest $request): RedirectResponse
    {
        $order = $this->orderContract->createOrderForVisit($request->user(), $request->validated(), $request);

        return back()->with('success', "Order laboratorium {$order->order_number} berhasil dikirim.");
    }

    public function recordSample(RecordLabSampleRequest $request, LabOrder $labOrder): RedirectResponse
    {
        $sample = $this->workflowService->recordSample($request->user(), $labOrder, $request->validated(), $request);

        return redirect()->route('lab.index', ['order_id' => $labOrder->id])
            ->with('success', "Sampel {$sample->sample_code} berhasil dicatat ({$sample->status}).");
    }

    public function cancelOrder(Request $request, LabOrder $labOrder): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->workflowService->cancelOrder($request->user(), $labOrder, (string) $validated['reason'], $request);

        return redirect()->route('lab.index', ['status' => 'done', 'order_id' => $labOrder->id])
            ->with('success', "Order laboratorium {$labOrder->order_number} berhasil dibatalkan.");
    }

    public function saveResult(SaveLabResultRequest $request, LabOrderItem $labOrderItem): RedirectResponse
    {
        $this->workflowService->enterResult($request->user(), $labOrderItem, $request->validated(), $request);

        return redirect()->route('lab.index', ['order_id' => $labOrderItem->lab_order_id])
            ->with('success', "Draft hasil pemeriksaan {$labOrderItem->test_name_snapshot} berhasil disimpan.");
    }

    public function validateResult(Request $request, LabResult $labResult): RedirectResponse
    {
        if (! $request->user()->hasPermission('lab_results.validate')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memvalidasi hasil laboratorium.');
        }

        $validated = $this->workflowService->validateResult($request->user(), $labResult, $request);
        $orderId = DB::table('lab_order_items')->where('id', $validated->lab_order_item_id)->value('lab_order_id');

        return redirect()->route('lab.index', ['order_id' => $orderId])
            ->with('success', 'Hasil pemeriksaan laboratorium telah divalidasi sebagai hasil final.');
    }

    public function correctResult(CorrectLabResultRequest $request, LabResult $labResult): RedirectResponse
    {
        $version = $this->workflowService->correctValidatedResult($request->user(), $labResult, $request->validated(), $request);
        $orderId = DB::table('lab_order_items')->where('id', $labResult->lab_order_item_id)->value('lab_order_id');

        return redirect()->route('lab.index', ['order_id' => $orderId])
            ->with('success', "Koreksi hasil laboratorium versi {$version->version_number} berhasil dicatat.");
    }

    public function printOrder(Request $request, LabOrder $labOrder): Response
    {
        if ($labOrder->clinic_id !== $request->user()->clinic_id) {
            abort(403, 'Order laboratorium berada di luar cakupan klinik Anda.');
        }

        $labOrder->load([
            'orderer:id,name',
            'items.test:id,test_code,reference_range,default_unit',
            'items.result.validator:id,name',
            'items.result.versions.corrector:id,name',
        ]);

        $clinic = Clinic::query()->find($labOrder->clinic_id);
        $patient = DB::table('patients')->where('id', $labOrder->patient_id)->first(['patient_number', 'full_name', 'sex', 'date_of_birth']);
        $visit = DB::table('visits')->where('id', $labOrder->visit_id)->first(['visit_number', 'registered_at']);

        $finalItems = $labOrder->items
            ->filter(fn (LabOrderItem $item): bool => $item->result !== null && in_array($item->result->status, ['validated', 'corrected'], true))
            ->map(fn (LabOrderItem $item): array => [
                'id' => $item->id,
                'test_code' => $item->test?->test_code ?? '-',
                'test_name' => $item->test_name_snapshot,
                'reference_range' => $item->test?->reference_range,
                'result_text' => $item->result->result_text,
                'result_numeric' => $item->result->result_numeric,
                'result_unit' => $item->result->result_unit ?? $item->test?->default_unit,
                'reference_min' => $item->result->reference_min,
                'reference_max' => $item->result->reference_max,
                'qualitative_flag' => $item->result->qualitative_flag,
                'interpretation' => $item->result->interpretation,
                'status' => $item->result->status,
                'validator_name' => $item->result->validator?->name ?? 'Petugas Laboratorium',
                'validated_at' => $item->result->validated_at?->toIso8601String(),
                'versions' => $item->result->versions->map(fn ($ver): array => [
                    'version_number' => $ver->version_number,
                    'correction_reason' => $ver->correction_reason,
                    'corrector_name' => $ver->corrector?->name ?? 'Petugas',
                    'corrected_at' => $ver->corrected_at?->toIso8601String(),
                ])->values()->all(),
            ])
            ->values();

        return Inertia::render('Laboratory::LabResultPrint', [
            'clinic' => [
                'name' => $clinic?->name ?? '[NAMA KLINIK]',
                'address' => $clinic?->address,
                'phone' => $clinic?->phone,
            ],
            'order' => [
                'id' => $labOrder->id,
                'order_number' => $labOrder->order_number,
                'priority' => $labOrder->priority,
                'status' => $labOrder->status,
                'ordered_by_name' => $labOrder->orderer?->name ?? 'Dokter',
                'ordered_at' => $labOrder->ordered_at?->toIso8601String(),
                'completed_at' => $labOrder->completed_at?->toIso8601String(),
                'visit_number' => $visit?->visit_number ?? '-',
            ],
            'patient' => [
                'patient_number' => $patient?->patient_number ?? '-',
                'full_name' => $patient?->full_name ?? 'Pasien',
                'sex' => $patient?->sex,
                'date_of_birth' => $patient?->date_of_birth,
            ],
            'items' => $finalItems,
        ]);
    }
}
