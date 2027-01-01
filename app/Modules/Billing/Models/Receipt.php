<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'receipts';

    protected $fillable = [
        'clinic_id',
        'payment_id',
        'receipt_number',
        'receipt_path',
        'generated_at',
        'generated_by',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function printLogs(): HasMany
    {
        return $this->hasMany(ReceiptPrintLog::class, 'receipt_id')->orderByDesc('printed_at');
    }
}
