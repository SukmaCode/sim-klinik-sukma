<?php

namespace App\Modules\Integration\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class IntegrationConfig extends Model
{
    use HasUuids;

    protected $table = 'integration_configs';

    protected $fillable = [
        'clinic_id',
        'provider',
        'environment',
        'is_enabled',
        'credential_ref',
        'settings',
        'last_verified_at',
    ];

    protected $hidden = [
        'credential_ref',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'settings' => 'array',
            'last_verified_at' => 'datetime',
        ];
    }
}
