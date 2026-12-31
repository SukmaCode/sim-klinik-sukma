<?php

namespace App\Modules\Audit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AccessLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'access_logs';

    protected $fillable = [
        'clinic_id',
        'user_id',
        'accessed_module',
        'action',
        'record_type',
        'record_id',
        'access_granted',
        'denial_reason',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'access_granted' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
