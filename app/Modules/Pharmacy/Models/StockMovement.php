<?php

namespace App\Modules\Pharmacy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $fillable = [
        'clinic_id',
        'medicine_id',
        'medicine_batch_id',
        'movement_type',
        'quantity_delta',
        'quantity_after',
        'source_type',
        'source_id',
        'reason',
        'performed_by',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'float',
            'quantity_after' => 'float',
            'occurred_at' => 'datetime',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
