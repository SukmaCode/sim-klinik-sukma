<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CloudAuditLog extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'cloud_audit_logs';

    const UPDATED_AT = null;

    protected $fillable = [
        'clinic_id',
        'actor_type',
        'actor_id',
        'action',
        'entity_type',
        'entity_id',
        'metadata',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
