<?php

namespace App\Modules\Clinic\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HealthCheckLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'health_check_logs';

    protected $fillable = [
        'clinic_id',
        'component',
        'status',
        'response_time_ms',
        'details',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'response_time_ms' => 'integer',
            'details' => 'array',
            'checked_at' => 'datetime',
        ];
    }
}
