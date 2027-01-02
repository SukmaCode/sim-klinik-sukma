<?php

namespace App\Modules\Visit\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Visit\Events\QueueUpdated;
use App\Modules\Visit\Models\QueueCall;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QueueService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function performAction(
        User $actor,
        QueueEntry $entry,
        string $action,
        ?string $notes,
        ?int $priorityLevel,
        Request $request,
    ): QueueEntry {
        if ($actor->clinic_id !== $entry->clinic_id) {
            abort(403, 'Antrean berada di luar cakupan klinik Anda.');
        }

        $updated = DB::transaction(function () use ($actor, $entry, $action, $notes, $priorityLevel, $request): QueueEntry {
            /** @var QueueEntry $locked */
            $locked = QueueEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $previousStatus = $locked->status;
            $newStatus = $previousStatus;

            switch ($action) {
                case 'call':
                    if (! in_array($previousStatus, ['waiting', 'skipped'], true)) {
                        throw ValidationException::withMessages(['action' => 'Hanya antrean menunggu atau dilewati yang dapat dipanggil.']);
                    }
                    $newStatus = 'called';
                    $locked->called_at = now();
                    break;
                case 'recall':
                    if ($previousStatus !== 'called') {
                        throw ValidationException::withMessages(['action' => 'Panggil ulang hanya tersedia untuk antrean berstatus dipanggil.']);
                    }
                    $newStatus = 'called';
                    $locked->called_at = now();
                    break;
                case 'start':
                    if (! in_array($previousStatus, ['waiting', 'called', 'skipped'], true)) {
                        throw ValidationException::withMessages(['action' => 'Antrean ini tidak dapat dimulai layanannya.']);
                    }
                    $newStatus = 'serving';
                    $locked->serving_at = now();
                    break;
                case 'skip':
                    if (! in_array($previousStatus, ['waiting', 'called'], true)) {
                        throw ValidationException::withMessages(['action' => 'Antrean ini tidak dapat dilewati.']);
                    }
                    $newStatus = 'skipped';
                    break;
                case 'complete':
                    if (! in_array($previousStatus, ['called', 'serving'], true)) {
                        throw ValidationException::withMessages(['action' => 'Hanya antrean yang dipanggil atau sedang dilayani yang dapat diselesaikan.']);
                    }
                    $newStatus = 'completed';
                    $locked->completed_at = now();
                    break;
                case 'cancel':
                    if (in_array($previousStatus, ['completed', 'cancelled'], true)) {
                        throw ValidationException::withMessages(['action' => 'Antrean ini sudah berakhir.']);
                    }
                    $newStatus = 'cancelled';
                    break;
                case 'priority_change':
                    $locked->priority_level = max(0, (int) ($priorityLevel ?? 0));
                    break;
                default:
                    throw ValidationException::withMessages(['action' => 'Aksi antrean tidak dikenali.']);
            }

            $locked->status = $newStatus;
            $locked->save();

            QueueCall::query()->create([
                'queue_entry_id' => $locked->id,
                'called_by' => $actor->id,
                'call_type' => $action,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'notes' => $notes,
            ]);

            if ($action === 'start') {
                $visit = Visit::query()->find($locked->visit_id);
                if ($visit && in_array($visit->status, ['draft', 'registered', 'waiting'], true)) {
                    $visit->forceFill([
                        'status' => 'in_service',
                        'started_at' => $visit->started_at ?? now(),
                        'updated_by' => $actor->id,
                    ])->save();
                }
            }

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'visit',
                action: "queue.{$action}",
                recordType: 'queue_entries',
                recordId: $locked->id,
                oldValues: ['status' => $previousStatus],
                newValues: ['status' => $newStatus, 'priority_level' => $locked->priority_level],
                reason: $notes,
                request: $request,
            );

            return $locked;
        });

        try {
            $queueTypeName = (string) (DB::table('queue_types')->where('id', $updated->queue_type_id)->value('name') ?? 'Poli');
            $patientName = DB::table('visits')
                ->join('patients', 'patients.id', '=', 'visits.patient_id')
                ->where('visits.id', $updated->visit_id)
                ->value('patients.full_name');

            event(new QueueUpdated(
                clinicId: $updated->clinic_id,
                displayNumber: $updated->display_number,
                queueTypeName: $queueTypeName,
                status: $updated->status,
                patientInitials: QueueUpdated::initialsFromName($patientName),
                calledAt: $updated->called_at?->toIso8601String(),
            ));
        } catch (\Throwable $e) {
            report($e);
        }

        return $updated;
    }
}
