<?php

namespace App\Modules\Visit\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// ponytail: ShouldBroadcastNow avoids queue lag on local LAN; switch to ShouldBroadcast if traffic spikes.
class QueueUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly string $clinicId,
        public readonly string $displayNumber,
        public readonly string $queueTypeName,
        public readonly string $status,
        public readonly string $patientInitials,
        public readonly ?string $calledAt = null,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("clinic.{$this->clinicId}.queue"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'queue.updated';
    }

    /** @return array<string, ?string> */
    public function broadcastWith(): array
    {
        // Privacy guard: never broadcast full name, NIK, RM, or diagnosis.
        return [
            'clinic_id' => $this->clinicId,
            'display_number' => $this->displayNumber,
            'queue_type_name' => $this->queueTypeName,
            'status' => $this->status,
            'patient_initials' => $this->patientInitials,
            'called_at' => $this->calledAt,
        ];
    }

    public static function initialsFromName(?string $name): string
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return 'P.';
        }

        $parts = preg_split('/\s+/', $clean) ?: [];
        $initials = [];
        foreach (array_slice($parts, 0, 3) as $part) {
            if ($part !== '') {
                $initials[] = mb_strtoupper(mb_substr($part, 0, 1)).'.';
            }
        }

        return count($initials) > 0 ? implode(' ', $initials) : 'P.';
    }
}
