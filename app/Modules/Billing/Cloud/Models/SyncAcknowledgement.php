<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SyncAcknowledgement extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'sync_acknowledgements';

    public $timestamps = false;

    protected $fillable = [
        'clinic_id',
        'payment_intent_id',
        'local_payment_id',
        'local_payment_number',
        'acknowledged_at',
        'acknowledgement_key',
        'response_metadata',
    ];

    protected function casts(): array
    {
        return [
            'response_metadata' => 'array',
            'acknowledged_at' => 'datetime',
        ];
    }
}
