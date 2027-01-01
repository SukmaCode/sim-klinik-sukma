<?php

namespace App\Modules\Pharmacy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prescription extends Model
{
    use HasUuids;

    protected $table = 'prescriptions';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'patient_id',
        'prescription_number',
        'prescribed_by',
        'status',
        'prescribed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'prescribed_at' => 'datetime',
        ];
    }

    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescribed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class, 'prescription_id');
    }

    public function dispensings(): HasMany
    {
        return $this->hasMany(Dispensing::class, 'prescription_id')->orderByDesc('created_at');
    }
}
