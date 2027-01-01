<?php

namespace App\Modules\Visit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    use HasUuids;

    protected $table = 'visits';

    protected $fillable = [
        'clinic_id',
        'visit_number',
        'patient_id',
        'appointment_id',
        'primary_practitioner_id',
        'visit_type',
        'registration_type',
        'payment_guarantee',
        'chief_complaint',
        'status',
        'registered_at',
        'started_at',
        'completed_at',
        'cancelled_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function services(): HasMany
    {
        return $this->hasMany(VisitService::class);
    }

    public function queueEntries(): HasMany
    {
        return $this->hasMany(QueueEntry::class);
    }
}
