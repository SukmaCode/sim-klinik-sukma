<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispensingItem extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'dispensing_items';

    protected $fillable = [
        'dispensing_id',
        'prescription_item_id',
        'medicine_id',
        'medicine_batch_id',
        'unit_id',
        'quantity_dispensed',
        'unit_price_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity_dispensed' => 'float',
            'unit_price_snapshot' => 'float',
        ];
    }

    public function dispensing(): BelongsTo
    {
        return $this->belongsTo(Dispensing::class, 'dispensing_id');
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
