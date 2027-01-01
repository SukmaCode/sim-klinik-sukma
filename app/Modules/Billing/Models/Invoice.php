<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasUuids;

    protected $table = 'invoices';

    protected $fillable = [
        'clinic_id',
        'invoice_number',
        'visit_id',
        'patient_id',
        'status',
        'currency',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'rounding_amount',
        'total_amount',
        'amount_paid',
        'balance_due',
        'issued_at',
        'due_at',
        'created_by',
        'voided_by',
        'voided_at',
        'void_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount_amount' => 'float',
            'tax_amount' => 'float',
            'rounding_amount' => 'float',
            'total_amount' => 'float',
            'amount_paid' => 'float',
            'balance_due' => 'float',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id')->orderByDesc('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
