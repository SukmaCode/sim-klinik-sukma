<?php

namespace App\Modules\MedicalRecord\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VitalSign extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'vital_signs';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'patient_id',
        'recorded_by',
        'measured_at',
        'systolic_mmhg',
        'diastolic_mmhg',
        'heart_rate_bpm',
        'respiratory_rate',
        'temperature_c',
        'oxygen_saturation',
        'weight_kg',
        'height_cm',
        'bmi',
        'pain_scale',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'systolic_mmhg' => 'float',
            'diastolic_mmhg' => 'float',
            'heart_rate_bpm' => 'float',
            'respiratory_rate' => 'float',
            'temperature_c' => 'float',
            'oxygen_saturation' => 'float',
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'bmi' => 'float',
            'pain_scale' => 'integer',
        ];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
