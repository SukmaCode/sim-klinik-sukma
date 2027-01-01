<?php

namespace App\Modules\Visit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitService extends Model
{
    use HasUuids;

    protected $table = 'visit_services';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'service_id',
        'performed_by',
        'quantity',
        'unit_price',
        'discount_amount',
        'line_total',
        'status',
        'performed_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'performed_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
