<?php

namespace App\Modules\MedicalRecord\Models;

use App\Modules\Clinic\Models\Practitioner;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalAction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'clinical_actions';

    protected $fillable = [
        'clinic_id',
        'visit_id',
        'medical_record_id',
        'action_code',
        'action_name',
        'performed_by',
        'performed_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'datetime',
        ];
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class, 'performed_by');
    }
}
