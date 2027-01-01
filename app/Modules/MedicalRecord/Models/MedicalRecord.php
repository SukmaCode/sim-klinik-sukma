<?php

namespace App\Modules\MedicalRecord\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalRecord extends Model
{
    use HasUuids;

    protected $table = 'medical_records';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'patient_id',
        'record_type',
        'author_user_id',
        'signed_by',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'notes',
        'structured_data',
        'status',
        'recorded_at',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'structured_data' => 'array',
            'recorded_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(MedicalRecordAmendment::class, 'medical_record_id')->orderBy('version_number');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'medical_record_id')->orderBy('diagnosis_type')->orderBy('recorded_at');
    }

    public function clinicalActions(): HasMany
    {
        return $this->hasMany(ClinicalAction::class, 'medical_record_id')->orderBy('created_at');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(MedicalRecordAccessLog::class, 'medical_record_id')->orderByDesc('accessed_at');
    }
}
