<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purchase_order_items';

    protected $fillable = [
        'purchase_order_id',
        'medicine_id',
        'unit_id',
        'quantity_ordered',
        'unit_cost',
        'quantity_received',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'float',
            'unit_cost' => 'float',
            'quantity_received' => 'float',
            'line_total' => 'float',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
