<?php

namespace App\Modules\Pharmacy\Contracts;

use Illuminate\Support\Facades\DB;

class PharmacyBillingQuery
{
    /**
     * Mengembalikan item obat yang SUDAH diserahkan (dispensed/partially_dispensed) untuk ditagihkan di Kasir.
     *
     * @return list<array{id: string, item_code: string, description: string, unit_name: string, quantity: float, unit_price: float, line_total: float}>
     */
    public function billableDispensingsForVisit(string $clinicId, string $visitId): array
    {
        return DB::table('dispensing_items')
            ->join('dispensings', 'dispensings.id', '=', 'dispensing_items.dispensing_id')
            ->join('prescriptions', 'prescriptions.id', '=', 'dispensings.prescription_id')
            ->join('medicines', 'medicines.id', '=', 'dispensing_items.medicine_id')
            ->join('units', 'units.id', '=', 'dispensing_items.unit_id')
            ->where('dispensings.clinic_id', $clinicId)
            ->where('prescriptions.visit_id', $visitId)
            ->where('dispensings.status', '!=', 'cancelled')
            ->orderBy('dispensings.created_at')
            ->get([
                'dispensing_items.id',
                'medicines.medicine_code',
                'medicines.name as description',
                'units.unit_name',
                'dispensing_items.quantity_dispensed',
                'dispensing_items.unit_price_snapshot',
            ])
            ->map(function ($row): array {
                $qty = (float) $row->quantity_dispensed;
                $unitPrice = (float) $row->unit_price_snapshot;

                return [
                    'id' => $row->id,
                    'item_code' => $row->medicine_code,
                    'description' => $row->description,
                    'unit_name' => $row->unit_name,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'line_total' => round($qty * $unitPrice, 0),
                ];
            })
            ->all();
    }
}
