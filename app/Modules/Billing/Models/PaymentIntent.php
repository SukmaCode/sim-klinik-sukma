<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentIntent extends Model
{
    use HasUuids;

    protected $table = 'payment_intents';

    protected $fillable = [
        'clinic_id',
        'invoice_id',
        'cloud_payment_intent_id',
        'provider',
        'order_id',
        'amount',
        'currency',
        'provider_transaction_id',
        'payment_status',
        'sync_status',
        'expires_at',
        'paid_at',
        'last_synced_at',
        'provider_reference',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'provider_reference' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'payment_intent_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(PaymentSyncLog::class, 'payment_intent_id')->orderByDesc('started_at');
    }
}
