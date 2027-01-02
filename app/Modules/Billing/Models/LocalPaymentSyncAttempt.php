<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LocalPaymentSyncAttempt extends Model
{
    use HasUuids;

    protected $table = 'payment_sync_attempts';

    public $timestamps = false;

    protected $fillable = [
        'payment_sync_log_id',
        'attempt_number',
        'attempted_at',
        'result',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'attempted_at' => 'datetime',
        ];
    }
}
