<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'sandbox_signing_key' => env('MIDTRANS_SANDBOX_SIGNING_KEY', 'SB-Mid-server-local-sandbox-sim'),
    ],

    'cloud_payment' => [
        'mode' => env('CLOUD_PAYMENT_MODE', 'in_process'),
        'base_url' => rtrim((string) env('CLOUD_PAYMENT_BASE_URL', ''), '/'),
        'api_key' => env('CLOUD_PAYMENT_API_KEY', 'sk_clinic_local_dev_key_2026'),
        'clinic_code' => env('CLOUD_PAYMENT_CLINIC_CODE', 'KLINIK-UTAMA'),
    ],

    'backup' => [
        'encryption_key' => env('BACKUP_ENCRYPTION_KEY', ''),
        'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', ''),
        'mysql_path' => env('BACKUP_MYSQL_PATH', ''),
    ],

];
