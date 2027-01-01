<?php

namespace App\Modules\Patient\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientAllergy extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'patient_allergies';

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'allergen',
        'reaction',
        'severity',
        'notes',
        'recorded_by',
        'recorded_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
