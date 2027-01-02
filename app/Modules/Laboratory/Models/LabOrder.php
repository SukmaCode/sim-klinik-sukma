<?php

namespace App\Modules\Laboratory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrder extends Model
{
    use HasUuids;

    protected $table = 'lab_orders';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'patient_id',
        'order_number',
        'ordered_by',
        'status',
        'priority',
        'ordered_at',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function orderer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LabOrderItem::class, 'lab_order_id')->orderBy('created_at');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(LabSample::class, 'lab_order_id')->orderByDesc('created_at');
    }
}
