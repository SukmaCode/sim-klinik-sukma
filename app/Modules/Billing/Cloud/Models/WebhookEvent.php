<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'webhook_events';

    public $timestamps = false;

    protected $fillable = [
        'clinic_id',
        'payment_intent_id',
        'provider',
        'provider_event_id',
        'event_type',
        'provider_transaction_id',
        'signature_verified',
        'verification_method',
        'payload_hash',
        'payload_redacted',
        'raw_payload_ciphertext',
        'processing_status',
        'received_at',
        'processed_at',
        'error_code',
        'error_message',
    ];

    protected $hidden = ['raw_payload_ciphertext'];

    protected function casts(): array
    {
        return [
            'signature_verified' => 'boolean',
            'payload_redacted' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
