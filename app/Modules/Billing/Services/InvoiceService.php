<?php

namespace App\Modules\Billing\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Laboratory\Contracts\LaboratoryBillingQuery;
use App\Modules\Pharmacy\Contracts\PharmacyBillingQuery;
use App\Modules\Visit\Contracts\VisitGateway;
use App\Modules\Visit\Models\Visit;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly VisitGateway $visitGateway,
        private readonly PharmacyBillingQuery $pharmacyBillingQuery,
        private readonly LaboratoryBillingQuery $laboratoryBillingQuery,
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membuat invoice dari layanan kunjungan & obat yang SUDAH diserahkan (tanpa duplikasi item).
     * Keputusan owner B.4: Rupiah bulat, pajak default 0, diskon nominal opsional per invoice.
     *
     * @param  array{discount_amount?: float|int|string|null, notes?: ?string}  $options
     */
    public function generateFromVisit(User $actor, Visit $visit, array $options = [], ?Request $request = null): Invoice
    {
        if ($visit->clinic_id !== $actor->clinic_id) {
            abort(403, 'Kunjungan berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $visit, $options, $request): Invoice {
            $alreadyInvoiced = DB::table('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->where('invoices.clinic_id', $actor->clinic_id)
                ->where('invoices.visit_id', $visit->id)
                ->whereNotIn('invoices.status', ['void', 'cancelled'])
                ->whereNotNull('invoice_items.source_type')
                ->whereNotNull('invoice_items.source_id')
                ->get(['invoice_items.source_type', 'invoice_items.source_id'])
                ->map(fn ($row): string => "{$row->source_type}:{$row->source_id}")
                ->flip()
                ->all();

            $newItems = [];

            foreach ($this->visitGateway->billableServicesForVisit($actor->clinic_id, $visit->id) as $srv) {
                $key = "visit_services:{$srv['id']}";
                if (isset($alreadyInvoiced[$key])) {
                    continue;
                }

                $unitPrice = round((float) $srv['unit_price'], 0);
                $qty = (float) $srv['quantity'];
                $discount = round((float) $srv['discount_amount'], 0);
                $lineTotal = max(0, round(($unitPrice * $qty) - $discount, 0));

                $newItems[] = [
                    'item_type' => 'service',
                    'source_type' => 'visit_services',
                    'source_id' => $srv['id'],
                    'service_id' => $srv['service_id'],
                    'item_code_snapshot' => $srv['service_code'],
                    'description_snapshot' => $srv['description'],
                    'quantity' => $qty,
                    'unit_name_snapshot' => 'Layanan',
                    'unit_price' => $unitPrice,
                    'discount_amount' => $discount,
                    'tax_amount' => 0,
                    'line_total' => $lineTotal,
                ];
            }

            foreach ($this->pharmacyBillingQuery->billableDispensingsForVisit($actor->clinic_id, $visit->id) as $med) {
                $key = "dispensing_items:{$med['id']}";
                if (isset($alreadyInvoiced[$key])) {
                    continue;
                }

                $unitPrice = round((float) $med['unit_price'], 0);
                $qty = (float) $med['quantity'];
                $lineTotal = max(0, round($unitPrice * $qty, 0));

                $newItems[] = [
                    'item_type' => 'medicine',
                    'source_type' => 'dispensing_items',
                    'source_id' => $med['id'],
                    'service_id' => null,
                    'item_code_snapshot' => $med['item_code'],
                    'description_snapshot' => $med['description'],
                    'quantity' => $qty,
                    'unit_name_snapshot' => $med['unit_name'],
                    'unit_price' => $unitPrice,
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                    'line_total' => $lineTotal,
                ];
            }

            foreach ($this->laboratoryBillingQuery->billableLabItemsForVisit($actor->clinic_id, $visit->id) as $lab) {
                $key = "lab_order_items:{$lab['id']}";
                if (isset($alreadyInvoiced[$key])) {
                    continue;
                }

                $unitPrice = round((float) $lab['unit_price'], 0);
                $lineTotal = max(0, $unitPrice);

                $newItems[] = [
                    'item_type' => 'lab',
                    'source_type' => 'lab_order_items',
                    'source_id' => $lab['id'],
                    'service_id' => null,
                    'item_code_snapshot' => $lab['item_code'],
                    'description_snapshot' => $lab['description'],
                    'quantity' => 1.0,
                    'unit_name_snapshot' => $lab['unit_name'],
                    'unit_price' => $unitPrice,
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                    'line_total' => $lineTotal,
                ];
            }

            if (count($newItems) === 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tidak ada layanan atau obat baru yang belum ditagihkan untuk kunjungan ini.',
                ]);
            }

            $subtotal = array_sum(array_column($newItems, 'line_total'));
            $discountAmount = max(0, round((float) ($options['discount_amount'] ?? 0), 0));
            if ($discountAmount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Diskon tidak boleh melebihi subtotal tagihan.',
                ]);
            }

            $totalAmount = max(0, $subtotal - $discountAmount);
            $prefix = 'INV-'.now()->format('Ymd').'-';
            $invoiceNumber = $this->numberGenerator->next('invoices', 'invoice_number', $actor->clinic_id, $prefix);

            $invoice = Invoice::query()->create([
                'clinic_id' => $actor->clinic_id,
                'invoice_number' => $invoiceNumber,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'status' => $totalAmount == 0.0 ? 'paid' : 'open',
                'currency' => 'IDR',
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => 0,
                'rounding_amount' => 0,
                'total_amount' => $totalAmount,
                'amount_paid' => 0,
                'balance_due' => $totalAmount,
                'issued_at' => now(),
                'created_by' => $actor->id,
                'notes' => $options['notes'] ?? null,
            ]);

            foreach ($newItems as $item) {
                InvoiceItem::query()->create([
                    'invoice_id' => $invoice->id,
                    ...$item,
                ]);
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'invoice.created',
                recordType: 'invoices',
                recordId: $invoice->id,
                newValues: ['invoice_number' => $invoiceNumber, 'visit_id' => $visit->id, 'total_amount' => $totalAmount],
                request: $request,
            );

            return $invoice;
        });
    }

    public function voidInvoice(User $actor, Invoice $invoice, string $reason, ?Request $request = null): Invoice
    {
        if ($invoice->clinic_id !== $actor->clinic_id) {
            abort(403, 'Invoice berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $invoice, $reason, $request): Invoice {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['void', 'cancelled', 'paid'], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice yang sudah lunas atau sudah dibatalkan tidak dapat di-void.',
                ]);
            }

            if ($locked->amount_paid > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice sudah memiliki pembayaran. Gunakan fitur refund terlebih dahulu sebelum void.',
                ]);
            }

            $oldStatus = $locked->status;
            $locked->forceFill([
                'status' => 'void',
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
                'balance_due' => 0,
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'invoice.voided',
                recordType: 'invoices',
                recordId: $locked->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'void'],
                reason: $reason,
                request: $request,
            );

            return $locked;
        });
    }
}
