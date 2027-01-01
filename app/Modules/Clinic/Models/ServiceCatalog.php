<?php

namespace App\Modules\Clinic\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ServiceCatalog extends Model
{
    use HasUuids;

    protected $table = 'service_catalog';

    protected $fillable = [
        'clinic_id',
        'service_code',
        'name',
        'category',
        'description',
        'default_price',
        'is_billable',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_price' => 'decimal:2',
            'is_billable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
