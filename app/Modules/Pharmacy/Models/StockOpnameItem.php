<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'stock_opname_items';

    // variance_quantity is a MySQL STORED generated column; never include in $fillable.
    protected $fillable = [
        'stock_opname_id',
        'medicine_id',
        'medicine_batch_id',
        'system_quantity',
        'counted_quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'system_quantity' => 'float',
            'counted_quantity' => 'float',
            'variance_quantity' => 'float',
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
}
