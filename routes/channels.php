<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('clinic.{clinicId}.queue', function ($user, string $clinicId): bool {
    return $user->clinic_id === $clinicId && $user->hasPermission('visits.view');
});
