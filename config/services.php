<?php

return [
    'device_api_key' => env('DEVICE_API_KEY'),
    'id_verification_disk' => env('ID_VERIFICATION_DISK', 'id_verifications'),

    /*
     * Shared password for the demo admin/rider logins created by
     * `php artisan demo:provision-accounts`. Null by default so the command
     * refuses to invent one; supply it per environment instead of committing it.
     */
    'demo_account_password' => env('DEMO_ACCOUNT_PASSWORD'),

    /*
     * On-board display (ESP32 + 16x2 LCD) polling. The countdown runs locally
     * on the device between polls, so this only needs to be frequent enough to
     * keep a rider's view of the clock honest and to notice a newly-set
     * deadline promptly.
     */
    'device_display' => [
        'poll_after_seconds' => (int) env('DEVICE_DISPLAY_POLL_SECONDS', 15),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY', ''),
    ],

    'geofence' => [
        'default_radius' => (int) env('GEOFENCE_DEFAULT_RADIUS', 500),
        'warning_threshold' => (int) env('GEOFENCE_WARNING_THRESHOLD', 100),
        'center_lat' => (float) env('GEOFENCE_CENTER_LAT', 14.5995),
        'center_lng' => (float) env('GEOFENCE_CENTER_LNG', 120.9842),
    ],

    'rental' => [
        'rate_per_block' => (float) env('RENTAL_RATE_PER_BLOCK', 30.00),
        'max_duration_hours' => (int) env('RENTAL_MAX_DURATION_HOURS', 12),
        'deposit_amount' => (float) env('DEPOSIT_AMOUNT', 100.00),
    ],

    'paymongo' => [
        'secret_key' => env('PAYMONGO_SECRET_KEY'),
        'public_key' => env('PAYMONGO_PUBLIC_KEY'),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
        'base_url' => env('PAYMONGO_BASE_URL', 'https://api.paymongo.com/v1'),
        'timeout' => (int) env('PAYMONGO_TIMEOUT', 30),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],
];
