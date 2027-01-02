<?php

namespace App\Modules\Laboratory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabResultVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'lab_result_versions';

    protected $fillable = [
        'lab_result_id',
        'version_number',
        'previous_result',
        'corrected_result',
        'correction_reason',
        'corrected_by',
        'corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'previous_result' => 'array',
            'corrected_result' => 'array',
            'corrected_at' => 'datetime',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(LabResult::class, 'lab_result_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
