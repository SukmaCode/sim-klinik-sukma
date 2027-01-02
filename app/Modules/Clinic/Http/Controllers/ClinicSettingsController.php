<?php

namespace App\Modules\Clinic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Http\Requests\StorePractitionerRequest;
use App\Modules\Clinic\Http\Requests\StoreServiceRequest;
use App\Modules\Clinic\Http\Requests\UpdateClinicProfileRequest;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\Clinic\Services\ClinicMasterService;
use App\Modules\Clinic\Services\HealthCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClinicSettingsController extends Controller
{
    public function __construct(
        private readonly ClinicMasterService $masterService,
        private readonly HealthCheckService $healthCheckService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $clinic = Clinic::query()->findOrFail($clinicId);

        $services = ServiceCatalog::query()
            ->where('clinic_id', $clinicId)
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (ServiceCatalog $service): array => [
                'id' => $service->id,
                'service_code' => $service->service_code,
                'name' => $service->name,
                'category' => $service->category,
                'description' => $service->description,
                'default_price' => (float) $service->default_price,
                'is_billable' => $service->is_billable,
                'is_active' => $service->is_active,
            ]);

        $practitioners = Practitioner::query()
            ->where('clinic_id', $clinicId)
            ->with('user:id,name,username,status')
            ->get()
            ->map(fn (Practitioner $item): array => [
                'id' => $item->id,
                'user_id' => $item->user_id,
                'user_name' => $item->user?->name ?? 'Staf',
                'username' => $item->user?->username,
                'practitioner_type' => $item->practitioner_type,
                'license_number' => $item->license_number,
                'specialty' => $item->specialty,
                'is_active' => $item->is_active,
            ])
            ->sortBy('user_name')
            ->values();

        $linkedUserIds = $practitioners->pluck('user_id')->all();

        $availableUsers = User::query()
            ->where('clinic_id', $clinicId)
            ->where('status', 'active')
            ->when(count($linkedUserIds) > 0, fn ($query) => $query->whereNotIn('id', $linkedUserIds))
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $paymentMethods = DB::table('payment_methods')
            ->where('clinic_id', $clinicId)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'method_type', 'requires_gateway', 'is_active'])
            ->map(fn ($row): array => [
                'id' => $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'method_type' => $row->method_type,
                'requires_gateway' => (bool) $row->requires_gateway,
                'is_active' => (bool) $row->is_active,
            ])
            ->values();

        return Inertia::render('Clinic::SettingsIndex', [
            'clinicProfile' => [
                'id' => $clinic->id,
                'clinic_code' => $clinic->clinic_code,
                'name' => $clinic->name,
                'legal_name' => $clinic->legal_name,
                'address' => $clinic->address,
                'phone' => $clinic->phone,
                'email' => $clinic->email,
                'timezone' => $clinic->timezone,
                'currency' => $clinic->currency,
            ],
            'services' => $services,
            'practitioners' => $practitioners,
            'availableUsers' => $availableUsers,
            'paymentMethods' => $paymentMethods,
            'healthLogs' => $this->healthCheckService->latestLogs($clinicId, 12),
        ]);
    }

    public function updateProfile(UpdateClinicProfileRequest $request): RedirectResponse
    {
        $clinic = Clinic::query()->findOrFail($request->user()->clinic_id);
        $this->masterService->updateProfile($request->user(), $clinic, $request->validated(), $request);

        return redirect()->route('clinic.settings.index')
            ->with('success', 'Profil klinik berhasil diperbarui.');
    }

    public function storeService(StoreServiceRequest $request): RedirectResponse
    {
        $this->masterService->createService($request->user(), $request->validated(), $request);

        return redirect()->route('clinic.settings.index', ['tab' => 'services'])
            ->with('success', 'Layanan baru berhasil ditambahkan ke katalog.');
    }

    public function updateService(StoreServiceRequest $request, ServiceCatalog $service): RedirectResponse
    {
        $this->masterService->updateService($request->user(), $service, $request->validated(), $request);

        return redirect()->route('clinic.settings.index', ['tab' => 'services'])
            ->with('success', 'Data layanan dan tarif berhasil diperbarui.');
    }

    public function storePractitioner(StorePractitionerRequest $request): RedirectResponse
    {
        $this->masterService->createPractitioner($request->user(), $request->validated(), $request);

        return redirect()->route('clinic.settings.index', ['tab' => 'practitioners'])
            ->with('success', 'Tenaga kesehatan berhasil didaftarkan.');
    }

    public function updatePractitioner(StorePractitionerRequest $request, Practitioner $practitioner): RedirectResponse
    {
        $this->masterService->updatePractitioner($request->user(), $practitioner, $request->validated(), $request);

        return redirect()->route('clinic.settings.index', ['tab' => 'practitioners'])
            ->with('success', 'Data tenaga kesehatan berhasil diperbarui.');
    }

    public function runHealthCheck(Request $request): RedirectResponse
    {
        $this->healthCheckService->runAndLog($request->user()->clinic_id);

        return redirect()->route('clinic.settings.index', ['tab' => 'health'])
            ->with('success', 'Pemeriksaan kesehatan server lokal selesai dan dicatat ke log.');
    }

    public function togglePaymentMethod(Request $request, string $paymentMethod): RedirectResponse
    {
        $user = $request->user();
        $method = DB::table('payment_methods')
            ->where('clinic_id', $user->clinic_id)
            ->where('id', $paymentMethod)
            ->first();

        if (! $method) {
            abort(404, 'Metode pembayaran tidak ditemukan.');
        }

        if ($method->code === 'CASH' && (bool) $method->is_active) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran Tunai wajib tetap aktif sebagai cadangan mode offline.',
            ]);
        }

        $nextActive = ! (bool) $method->is_active;

        DB::table('payment_methods')
            ->where('id', $method->id)
            ->update(['is_active' => $nextActive]);

        $this->auditLogger->logActivity(
            clinicId: $user->clinic_id,
            actorUserId: $user->id,
            module: 'clinic',
            action: 'payment_method.toggled',
            recordType: 'payment_methods',
            recordId: $method->id,
            oldValues: ['code' => $method->code, 'is_active' => (bool) $method->is_active],
            newValues: ['code' => $method->code, 'is_active' => $nextActive],
            request: $request,
        );

        $statusLabel = $nextActive ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('clinic.settings.index')
            ->with('success', "Metode pembayaran {$method->name} berhasil {$statusLabel}.");
    }
}
