<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CloudPaymentIntent extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'cloud_payment_intents';

    protected $fillable = [
        'clinic_id',
        'local_invoice_id',
        'local_invoice_number',
        'order_id',
        'provider',
        'provider_transaction_id',
        'amount',
        'currency',
        'payment_status',
        'sync_status',
        'provider_payment_reference',
        'checkout_url',
        'qr_payload',
        'expires_at',
        'paid_at',
        'last_event_received_at',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'provider_payment_reference' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_event_received_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(CloudClinic::class, 'clinic_id');
    }
}
