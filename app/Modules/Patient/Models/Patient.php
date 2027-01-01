<?php

namespace App\Modules\Patient\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasUuids;

    protected $table = 'patients';

    protected $fillable = [
        'clinic_id',
        'patient_number',
        'full_name',
        'preferred_name',
        'sex',
        'date_of_birth',
        'place_of_birth',
        'marital_status',
        'occupation',
        'blood_type',
        'address',
        'city',
        'province',
        'postal_code',
        'status',
        'merged_into_patient_id',
        'merged_at',
        'merged_by',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'merged_at' => 'datetime',
        ];
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(PatientIdentifier::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }
}
