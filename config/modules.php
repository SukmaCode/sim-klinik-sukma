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
            'enabled' => false,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Clinic\Providers\ClinicServiceProvider::class,
        ],
        'Patient' => [
            'enabled' => false,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Patient\Providers\PatientServiceProvider::class,
        ],
        'Visit' => [
            'enabled' => false,
            'owner' => 'dev-1',
            'phase' => 1,
            'provider' => App\Modules\Visit\Providers\VisitServiceProvider::class,
        ],
        'MedicalRecord' => [
            'enabled' => false,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\MedicalRecord\Providers\MedicalRecordServiceProvider::class,
        ],
        'Pharmacy' => [
            'enabled' => false,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\Pharmacy\Providers\PharmacyServiceProvider::class,
        ],
        'Billing' => [
            'enabled' => false,
            'owner' => 'dev-2',
            'phase' => 1,
            'provider' => App\Modules\Billing\Providers\BillingServiceProvider::class,
        ],
        'Laboratory' => [
            'enabled' => false,
            'owner' => 'dev-2',
            'phase' => 2,
            'provider' => App\Modules\Laboratory\Providers\LaboratoryServiceProvider::class,
        ],
        'Reporting' => [
            'enabled' => false,
            'owner' => 'dev-2',
            'phase' => 2,
            'provider' => App\Modules\Reporting\Providers\ReportingServiceProvider::class,
        ],
    ],
];
