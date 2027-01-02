<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LabOrderItem extends Model
{
    use HasUuids;

    protected $table = 'lab_order_items';

    protected $fillable = [
        'lab_order_id',
        'lab_test_id',
        'sample_id',
        'test_name_snapshot',
        'price_snapshot',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot' => 'float',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }

    public function sample(): BelongsTo
    {
        return $this->belongsTo(LabSample::class, 'sample_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(LabResult::class, 'lab_order_item_id');
    }
}
