<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Laboratory\Http\Requests\StoreLabTestRequest;
use App\Modules\Laboratory\Models\LabTest;
use App\Modules\Laboratory\Services\LabMasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LabMasterController extends Controller
{
    public function __construct(
        private readonly LabMasterService $masterService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tests = LabTest::query()
            ->where('clinic_id', $user->clinic_id)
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
                'is_active' => $test->is_active,
            ])
            ->values();

        return Inertia::render('Laboratory::LabMasterIndex', [
            'tests' => $tests,
            'canManage' => $user->hasPermission('lab_results.validate') || $user->hasPermission('system.settings.manage'),
        ]);
    }

    public function store(StoreLabTestRequest $request): RedirectResponse
    {
        $test = $this->masterService->createTest($request->user(), $request->validated(), $request);

        return redirect()->route('lab.tests.index')
            ->with('success', "Jenis pemeriksaan {$test->name} berhasil ditambahkan.");
    }

    public function update(StoreLabTestRequest $request, LabTest $labTest): RedirectResponse
    {
        $this->masterService->updateTest($request->user(), $labTest, $request->validated(), $request);

        return redirect()->route('lab.tests.index')
            ->with('success', "Jenis pemeriksaan {$labTest->name} berhasil diperbarui.");
    }
}
