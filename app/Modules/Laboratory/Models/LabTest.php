<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LabTest extends Model
{
    use HasUuids;

    protected $table = 'lab_tests';

    protected $fillable = [
        'clinic_id',
        'test_code',
        'name',
        'specimen_type',
        'default_unit',
        'reference_range',
        'default_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_price' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
