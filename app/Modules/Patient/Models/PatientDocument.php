<?php

namespace App\Modules\Patient\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientDocument extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'patient_documents';

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'visit_id',
        'document_type',
        'original_filename',
        'storage_disk',
        'file_path',
        'mime_type',
        'file_size_bytes',
        'sha256_hash',
        'uploaded_by',
        'uploaded_at',
        'deleted_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
