<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        [$from, $to, $method] = $this->parseFilters($request);

        $methods = DB::table('payment_methods')
            ->where('clinic_id', $clinicId)
            ->where('requires_gateway', false)
            ->orderBy('code')
            ->get(['code', 'name']);

        return Inertia::render('Reporting::ReportsIndex', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'method' => $method,
            ],
            'methods' => $methods,
            'financial' => $this->reportingService->financialSummary($clinicId, $from, $to, $method),
            'operational' => $this->reportingService->operationalSummary($clinicId, $from, $to),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        [$from, $to, $method] = $this->parseFilters($request);

        return $this->reportingService->streamFinancialCsv($request->user(), $from, $to, $method, $request);
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    private function parseFilters(Request $request): array
    {
        $fromRaw = (string) $request->query('from', now()->startOfMonth()->toDateString());
        $toRaw = (string) $request->query('to', now()->toDateString());
        $method = (string) $request->query('method', 'all');

        try {
            $from = Carbon::parse($fromRaw);
        } catch (\Throwable) {
            $from = now()->startOfMonth();
        }

        try {
            $to = Carbon::parse($toRaw);
        } catch (\Throwable) {
            $to = now();
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, $method !== '' ? $method : 'all'];
    }
}
