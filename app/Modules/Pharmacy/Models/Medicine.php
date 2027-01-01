<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicine extends Model
{
    use HasUuids;

    protected $table = 'medicines';

    protected $fillable = [
        'clinic_id',
        'medicine_code',
        'name',
        'generic_name',
        'brand_name',
        'dosage_form',
        'strength',
        'base_unit_id',
        'minimum_stock',
        'default_selling_price',
        'is_prescription',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'minimum_stock' => 'float',
            'default_selling_price' => 'float',
            'is_prescription' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(MedicineBatch::class, 'medicine_id');
    }
}
