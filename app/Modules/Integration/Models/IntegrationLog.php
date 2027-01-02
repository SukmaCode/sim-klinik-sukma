<?php

namespace App\Modules\Integration\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    use HasUuids;

    protected $table = 'integration_logs';

    public $timestamps = false;

    protected $fillable = [
        'clinic_id',
        'provider',
        'direction',
        'operation',
        'external_reference',
        'status',
        'request_id',
        'response_code',
        'error_message',
        'request_metadata',
        'response_metadata',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'request_metadata' => 'array',
            'response_metadata' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
