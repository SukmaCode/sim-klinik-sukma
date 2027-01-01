<?php

namespace App\Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'units';

    protected $fillable = [
        'clinic_id',
        'unit_code',
        'unit_name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
