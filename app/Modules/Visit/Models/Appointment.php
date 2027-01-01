<?php

namespace App\Modules\Visit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use HasUuids;

    protected $table = 'appointments';

    protected $fillable = [
        'clinic_id',
        'appointment_number',
        'patient_id',
        'practitioner_id',
        'service_id',
        'scheduled_at',
        'duration_min',
        'status',
        'booking_source',
        'notes',
        'created_by',
        'cancelled_by',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'duration_min' => 'integer',
        ];
    }
}
