<?php

namespace App\Modules\Billing\Cloud\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CloudClinic extends Model
{
    use HasUuids;

    protected $connection = 'mysql_cloud';

    protected $table = 'cloud_clinics';

    protected $fillable = [
        'clinic_code',
        'display_name',
        'merchant_reference',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
