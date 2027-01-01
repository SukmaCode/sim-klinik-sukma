<?php

namespace App\Modules\MedicalRecord\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalRecordAmendment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'medical_record_amendments';

    protected $fillable = [
        'medical_record_id',
        'version_number',
        'reason',
        'previous_content',
        'amended_content',
        'amended_by',
        'reviewed_by',
        'amended_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'previous_content' => 'array',
            'amended_content' => 'array',
            'amended_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class, 'medical_record_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'amended_by');
    }
}
