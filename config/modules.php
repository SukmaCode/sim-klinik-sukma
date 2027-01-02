<?php

return [
    'namespace' => 'App\\Modules',
    'path' => app_path('Modules'),

    /*
    |--------------------------------------------------------------------------
    | Registry Modul SIM Klinik (Opsi B Custom Ringan)
    |--------------------------------------------------------------------------
    | enabled = true hanya untuk modul yang sudah memiliki ServiceProvider.
    | ownership dicatat untuk meminimalkan merge conflict pada tim 2 developer.
    */
    'modules' => [
        'Audit' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 0,
            'provider' => App\Modules\Audit\Providers\AuditServiceProvider::class,
        ],
        'Auth' => [
            'enabled' => true,
            'owner' => 'dev-1',
            'phase' => 0,
            'provider' => App\Modules\Auth\Providers\AuthServiceProvider::class,
        ],
        'Clinic' => [
            'enabled' => true,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Clinic\Providers\ClinicServiceProvider::class,
        ],
        'Patient' => [
            'enabled' => true,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Patient\Providers\PatientServiceProvider::class,
        ],
        'Visit' => [
            'enabled' => true,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Visit\Providers\VisitServiceProvider::class,
        ],
        'MedicalRecord' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\MedicalRecord\Providers\MedicalRecordServiceProvider::class,
        ],
        'Pharmacy' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\Pharmacy\Providers\PharmacyServiceProvider::class,
        ],
        'Billing' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\Billing\Providers\BillingServiceProvider::class,
        ],
        'Laboratory' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 2,
            'provider' => App\Modules\Laboratory\Providers\LaboratoryServiceProvider::class,
        ],
        'Reporting' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 2,
            'provider' => App\Modules\Reporting\Providers\ReportingServiceProvider::class,
        ],
        'Integration' => [
            'enabled' => true,
            'owner' => 'dev-2',
            'phase' => 3,
            'provider' => App\Modules\Integration\Providers\IntegrationServiceProvider::class,
        ],
    ],
];
