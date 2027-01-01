<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineBatch extends Model
{
    use HasUuids;

    protected $table = 'medicine_batches';

    protected $fillable = [
        'clinic_id',
        'medicine_id',
        'batch_number',
        'expiry_date',
        'received_date',
        'supplier_id',
        'unit_cost',
        'on_hand_quantity',
        'reserved_quantity',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'received_date' => 'date',
            'unit_cost' => 'float',
            'on_hand_quantity' => 'float',
            'reserved_quantity' => 'float',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }
}
