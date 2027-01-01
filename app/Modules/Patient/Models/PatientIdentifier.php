<?php

namespace App\Modules\Patient\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientIdentifier extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'patient_identifiers';

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'identifier_type',
        'identifier_hash',
        'identifier_value_encrypted',
        'is_primary',
        'verified_at',
    ];

    protected $hidden = [
        'identifier_hash',
        'identifier_value_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
