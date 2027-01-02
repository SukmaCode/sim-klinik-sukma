<?php

namespace App\Modules\Clinic\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupLog extends Model
{
    use HasUuids;

    protected $table = 'backup_logs';

    public $timestamps = false;

    protected $fillable = [
        'clinic_id',
        'backup_type',
        'storage_location',
        'status',
        'size_bytes',
        'checksum',
        'started_at',
        'finished_at',
        'verified_at',
        'error_message',
        'triggered_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
