<?php

namespace App\Modules\Visit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class QueueType extends Model
{
    use HasUuids;

    protected $table = 'queue_types';

    protected $fillable = [
        'clinic_id',
        'code',
        'name',
        'service_area',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
