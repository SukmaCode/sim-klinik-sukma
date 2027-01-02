<?php

namespace App\Modules\Laboratory\Contracts;

use Illuminate\Support\Facades\DB;

class LaboratoryBillingQuery
{
    /**
     * Mengembalikan item pemeriksaan laboratorium aktif (bukan cancelled/rejected) untuk ditagihkan di Kasir.
     *
     * @return list<array{id: string, item_code: string, description: string, unit_name: string, quantity: float, unit_price: float, line_total: float}>
     */
    public function billableLabItemsForVisit(string $clinicId, string $visitId): array
    {
        return DB::table('lab_order_items')
            ->join('lab_orders', 'lab_orders.id', '=', 'lab_order_items.lab_order_id')
            ->join('lab_tests', 'lab_tests.id', '=', 'lab_order_items.lab_test_id')
            ->where('lab_orders.clinic_id', $clinicId)
            ->where('lab_orders.visit_id', $visitId)
            ->whereNotIn('lab_orders.status', ['cancelled', 'rejected'])
            ->whereNotIn('lab_order_items.status', ['cancelled', 'rejected'])
            ->orderBy('lab_orders.ordered_at')
            ->get([
                'lab_order_items.id',
                'lab_tests.test_code',
                'lab_order_items.test_name_snapshot',
                'lab_order_items.price_snapshot',
            ])
            ->map(function ($row): array {
                $price = round((float) $row->price_snapshot, 0);

                return [
                    'id' => $row->id,
                    'item_code' => $row->test_code,
                    'description' => $row->test_name_snapshot,
                    'unit_name' => 'Pemeriksaan',
                    'quantity' => 1.0,
                    'unit_price' => $price,
                    'line_total' => $price,
                ];
            })
            ->all();
    }
}
