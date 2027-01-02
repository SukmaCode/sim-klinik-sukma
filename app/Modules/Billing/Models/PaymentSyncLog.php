<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentSyncLog extends Model
{
    use HasUuids;

    protected $table = 'payment_sync_logs';

    public $timestamps = false;

    protected $fillable = [
        'payment_intent_id',
        'direction',
        'event_reference',
        'status',
        'request_id',
        'error_code',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(LocalPaymentSyncAttempt::class, 'payment_sync_log_id');
    }
}
