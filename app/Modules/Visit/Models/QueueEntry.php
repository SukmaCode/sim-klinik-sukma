<?php

namespace App\Modules\Visit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QueueEntry extends Model
{
    use HasUuids;

    protected $table = 'queue_entries';

    protected $fillable = [
        'clinic_id',
        'queue_type_id',
        'visit_id',
        'queue_date',
        'queue_number',
        'display_number',
        'priority_level',
        'status',
        'called_at',
        'serving_at',
        'completed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'queue_date' => 'date:Y-m-d',
            'queue_number' => 'integer',
            'priority_level' => 'integer',
            'called_at' => 'datetime',
            'serving_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function queueType(): BelongsTo
    {
        return $this->belongsTo(QueueType::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function calls(): HasMany
    {
        return $this->hasMany(QueueCall::class)->orderByDesc('created_at');
    }
}
