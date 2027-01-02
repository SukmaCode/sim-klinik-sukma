<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CloudPaymentSyncAttempt extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'payment_sync_attempts';

    public $timestamps = false;

    protected $fillable = [
        'payment_intent_id',
        'attempt_number',
        'request_id',
        'status',
        'started_at',
        'finished_at',
        'error_code',
        'error_message',
        'response_metadata',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'response_metadata' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
