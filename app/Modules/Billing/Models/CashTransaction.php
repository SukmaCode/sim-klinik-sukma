<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashTransaction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'cash_transactions';

    protected $fillable = [
        'clinic_id',
        'cashier_shift_id',
        'transaction_type',
        'amount',
        'reason',
        'reference_type',
        'reference_id',
        'recorded_by',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
