<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceClient extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'service_clients';

    protected $fillable = [
        'clinic_id',
        'client_name',
        'api_key_hash',
        'allowed_scopes',
        'is_active',
        'expires_at',
        'last_used_at',
    ];

    protected $hidden = ['api_key_hash'];

    protected function casts(): array
    {
        return [
            'allowed_scopes' => 'array',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(CloudClinic::class, 'clinic_id');
    }

    public function hasScope(string $scope): bool
    {
        $scopes = $this->allowed_scopes ?? [];

        return in_array($scope, $scopes, true) || in_array('*', $scopes, true);
    }
}
