<?php

namespace App\Modules\Integration\Contracts;

interface IntegrationOutbox
{
    public function enqueueVisitRegistered(string $clinicId, string $visitId): void;

    public function enqueueDoctorNoteSigned(string $clinicId, string $visitId, string $medicalRecordId): void;
}
