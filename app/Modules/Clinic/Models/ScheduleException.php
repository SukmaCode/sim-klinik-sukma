<?php

namespace App\Modules\Clinic\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleException extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'schedule_exceptions';

    protected $fillable = [
        'clinic_id',
        'practitioner_id',
        'exception_date',
        'exception_type',
        'start_time',
        'end_time',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'exception_date' => 'date:Y-m-d',
            'created_at' => 'datetime',
        ];
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class);
    }
}
