<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CloudHealthLog extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'cloud_health_logs';

    public $timestamps = false;

    protected $fillable = [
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
