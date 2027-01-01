<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'payment_methods';

    protected $fillable = [
        'clinic_id',
        'code',
        'name',
        'method_type',
        'requires_gateway',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'requires_gateway' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
