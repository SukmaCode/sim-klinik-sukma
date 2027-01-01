<?php

namespace App\Modules\MedicalRecord\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MedicalRecordAccessLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'medical_record_access_logs';

    protected $fillable = [
        'clinic_id',
        'medical_record_id',
        'patient_id',
        'user_id',
        'action',
        'purpose',
        'access_granted',
        'ip_address',
        'accessed_at',
    ];

    protected function casts(): array
    {
        return [
            'access_granted' => 'boolean',
            'accessed_at' => 'datetime',
        ];
    }
}
