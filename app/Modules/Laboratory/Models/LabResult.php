<?php

namespace App\Modules\Laboratory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabResult extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'lab_results';

    protected $fillable = [
        'lab_order_item_id',
        'result_text',
        'result_numeric',
        'result_unit',
        'reference_min',
        'reference_max',
        'qualitative_flag',
        'interpretation',
        'status',
        'entered_by',
        'validated_by',
        'entered_at',
        'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'result_numeric' => 'float',
            'reference_min' => 'float',
            'reference_max' => 'float',
            'entered_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(LabOrderItem::class, 'lab_order_item_id');
    }

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LabResultVersion::class, 'lab_result_id')->orderBy('version_number');
    }
}
