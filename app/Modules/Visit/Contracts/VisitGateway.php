<?php

namespace App\Modules\Visit\Contracts;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Contracts\ClinicCatalogQuery;
use App\Modules\Visit\Models\Visit;
use App\Modules\Visit\Models\VisitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisitGateway
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TRANSITIONS = [
        'draft' => ['registered', 'waiting', 'cancelled'],
        'registered' => ['waiting', 'in_service', 'cancelled', 'no_show'],
        'waiting' => ['in_service', 'cancelled', 'no_show'],
        'in_service' => ['follow_up_required', 'ready_to_close', 'referred', 'cancelled'],
        'follow_up_required' => ['ready_to_close', 'completed', 'referred', 'cancelled'],
        'ready_to_close' => ['completed', 'follow_up_required', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
        'referred' => ['completed'],
    ];

    public function __construct(
        private readonly ClinicCatalogQuery $catalogQuery,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function addVisitService(
        string $visitId,
        string $serviceId,
        User $actor,
        ?string $practitionerId = null,
        float $quantity = 1,
        ?string $notes = null,
    ): VisitService {
        $visit = Visit::query()->where('clinic_id', $actor->clinic_id)->findOrFail($visitId);
        $service = $this->catalogQuery->findActiveService($actor->clinic_id, $serviceId);

        if (! $service) {
            throw ValidationException::withMessages([
                'service_id' => 'Layanan yang dipilih tidak aktif atau tidak ditemukan.',
            ]);
        }

        $unitPrice = (float) $service['default_price'];
        $lineTotal = round($unitPrice * $quantity, 2);

        return VisitService::query()->create([
            'clinic_id' => $actor->clinic_id,
            'visit_id' => $visit->id,
            'service_id' => $service['id'],
            'performed_by' => $practitionerId,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount_amount' => 0,
            'line_total' => $lineTotal,
            'status' => 'ordered',
            'notes' => $notes,
            'created_by' => $actor->id,
        ]);
    }

    /** @return list<array{id: string, service_id: string, service_code: string, description: string, quantity: float, unit_price: float, discount_amount: float, line_total: float}> */
    public function billableServicesForVisit(string $clinicId, string $visitId): array
    {
        return DB::table('visit_services')
            ->join('service_catalog', 'service_catalog.id', '=', 'visit_services.service_id')
            ->where('visit_services.clinic_id', $clinicId)
            ->where('visit_services.visit_id', $visitId)
            ->where('visit_services.status', '!=', 'cancelled')
            ->where('service_catalog.is_billable', true)
            ->get([
                'visit_services.id',
                'visit_services.service_id',
                'service_catalog.service_code',
                'service_catalog.name as description',
                'visit_services.quantity',
                'visit_services.unit_price',
                'visit_services.discount_amount',
                'visit_services.line_total',
            ])
            ->map(fn ($row): array => [
                'id' => $row->id,
                'service_id' => $row->service_id,
                'service_code' => $row->service_code,
                'description' => $row->description,
                'quantity' => (float) $row->quantity,
                'unit_price' => (float) $row->unit_price,
                'discount_amount' => (float) $row->discount_amount,
                'line_total' => (float) $row->line_total,
            ])
            ->all();
    }

    public function transitionStatus(string $clinicId, string $visitId, string $nextStatus, User $actor, ?string $reason = null): Visit
    {
        $visit = Visit::query()->where('clinic_id', $clinicId)->findOrFail($visitId);
        $allowed = self::ALLOWED_TRANSITIONS[$visit->status] ?? [];

        if ($visit->status !== $nextStatus && ! in_array($nextStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Status kunjungan tidak dapat diubah dari '{$visit->status}' ke '{$nextStatus}'.",
            ]);
        }

        if ($nextStatus === 'completed') {
            return $this->completeVisitIfEligible($clinicId, $visitId, $actor);
        }

        $oldStatus = $visit->status;
        $updates = ['status' => $nextStatus, 'updated_by' => $actor->id];

        if ($nextStatus === 'in_service' && $visit->started_at === null) {
            $updates['started_at'] = now();
        }
        if ($nextStatus === 'cancelled' && $visit->cancelled_at === null) {
            $updates['cancelled_at'] = now();
        }

        $visit->forceFill($updates)->save();

        $this->auditLogger->logActivity(
            clinicId: $clinicId,
            actorUserId: $actor->id,
            module: 'visit',
            action: 'visit.status_changed',
            recordType: 'visits',
            recordId: $visit->id,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $nextStatus],
            reason: $reason,
        );

        return $visit;
    }

    /**
     * Keputusan owner B.1: kunjungan hanya boleh completed setelah seluruh rangkaian
     * medis (RME dokter signed) dan administrasi/pembayaran (invoice lunas) tuntas.
     */
    public function completeVisitIfEligible(string $clinicId, string $visitId, User $actor): Visit
    {
        $visit = Visit::query()->where('clinic_id', $clinicId)->findOrFail($visitId);

        $hasSignedDoctorNote = DB::table('medical_records')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visit->id)
            ->where('record_type', 'doctor_note')
            ->where('status', 'signed')
            ->exists();

        if (! $hasSignedDoctorNote) {
            throw ValidationException::withMessages([
                'status' => 'Kunjungan belum dapat diselesaikan karena catatan dokter (RME) belum disahkan.',
            ]);
        }

        $hasPendingPrescription = DB::table('prescriptions')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visit->id)
            ->whereIn('status', ['created', 'queued', 'processing', 'partially_dispensed'])
            ->exists();

        if ($hasPendingPrescription) {
            throw ValidationException::withMessages([
                'status' => 'Kunjungan belum dapat diselesaikan karena masih ada resep obat yang belum selesai diserahkan oleh farmasi.',
            ]);
        }

        $hasPendingLabOrder = DB::table('lab_orders')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visit->id)
            ->whereIn('status', ['ordered', 'sample_collected', 'processing', 'needs_recollection'])
            ->exists();

        if ($hasPendingLabOrder) {
            throw ValidationException::withMessages([
                'status' => 'Kunjungan belum dapat diselesaikan karena masih ada order pemeriksaan laboratorium yang belum divalidasi.',
            ]);
        }

        $hasBillableService = DB::table('visit_services')
            ->join('service_catalog', 'service_catalog.id', '=', 'visit_services.service_id')
            ->where('visit_services.clinic_id', $clinicId)
            ->where('visit_services.visit_id', $visit->id)
            ->where('visit_services.status', '!=', 'cancelled')
            ->where('service_catalog.is_billable', true)
            ->exists();

        $hasDispensedItem = DB::table('dispensing_items')
            ->join('dispensings', 'dispensings.id', '=', 'dispensing_items.dispensing_id')
            ->join('prescriptions', 'prescriptions.id', '=', 'dispensings.prescription_id')
            ->where('dispensings.clinic_id', $clinicId)
            ->where('prescriptions.visit_id', $visit->id)
            ->where('dispensings.status', '!=', 'cancelled')
            ->exists();

        $hasBillableLabItem = DB::table('lab_order_items')
            ->join('lab_orders', 'lab_orders.id', '=', 'lab_order_items.lab_order_id')
            ->where('lab_orders.clinic_id', $clinicId)
            ->where('lab_orders.visit_id', $visit->id)
            ->whereNotIn('lab_orders.status', ['cancelled', 'rejected'])
            ->whereNotIn('lab_order_items.status', ['cancelled', 'rejected'])
            ->exists();

        $hasUnpaidInvoice = DB::table('invoices')
            ->where('clinic_id', $clinicId)
            ->where('visit_id', $visit->id)
            ->whereIn('status', ['draft', 'open', 'partially_paid', 'overdue'])
            ->exists();

        if ($hasUnpaidInvoice) {
            throw ValidationException::withMessages([
                'status' => 'Kunjungan belum dapat diselesaikan karena masih terdapat tagihan yang belum lunas.',
            ]);
        }

        if ($hasBillableService || $hasDispensedItem || $hasBillableLabItem) {
            $hasPaidInvoice = DB::table('invoices')
                ->where('clinic_id', $clinicId)
                ->where('visit_id', $visit->id)
                ->where('status', 'paid')
                ->exists();

            if (! $hasPaidInvoice) {
                throw ValidationException::withMessages([
                    'status' => 'Kunjungan memiliki layanan, obat, atau pemeriksaan lab yang harus dibuatkan tagihan dan dilunasi terlebih dahulu.',
                ]);
            }
        }

        $oldStatus = $visit->status;
        $visit->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $clinicId,
            actorUserId: $actor->id,
            module: 'visit',
            action: 'visit.completed',
            recordType: 'visits',
            recordId: $visit->id,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'completed'],
        );

        return $visit;
    }
}
