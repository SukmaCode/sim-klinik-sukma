<?php

namespace App\Modules\MedicalRecord\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Diagnosis extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'diagnoses';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'medical_record_id',
        'diagnosis_code',
        'coding_system',
        'diagnosis_name',
        'diagnosis_type',
        'notes',
        'recorded_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class, 'medical_record_id');
    }
}
