<?php

namespace App\Modules\Laboratory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabSample extends Model
{
    use HasUuids;

    protected $table = 'lab_samples';

    protected $fillable = [
        'clinic_id',
        'lab_order_id',
        'sample_code',
        'specimen_type',
        'status',
        'collected_by',
        'collected_at',
        'received_by',
        'received_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'collected_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
