<?php

declare(strict_types=1);

return [
    /*
     |--------------------------------------------------------------------------
     | SMS Service Master Toggle
     |--------------------------------------------------------------------------
     |
     | Disabled by default. When set to true in .env (SMS_ENABLED=true),
     | TicketLab will automatically dispatch queued SMS notifications
     | upon ticket issuance and broadcast announcements.
     |
     */

    'enabled' => (bool) env('SMS_ENABLED', false),

    /*
     |--------------------------------------------------------------------------
     | Default SMS Driver
     |--------------------------------------------------------------------------
     |
     | Supported: "null", "log", "mnotify", "twilio"
     |
     */

    'default' => env('SMS_DRIVER', 'null'),

    /*
     |--------------------------------------------------------------------------
     | Default Sender ID
     |--------------------------------------------------------------------------
     |
     | The approved alphanumeric sender header (max 11 chars on GSM networks).
     |
     */

    'sender_id' => env('SMS_SENDER_ID', env('ARKESEL_SENDER_ID', 'TicketLab')),

    /*
     |--------------------------------------------------------------------------
     | Arkesel (v2 SMS API)
     |--------------------------------------------------------------------------
     |
     | Platform-level defaults. Organizations may override the sender ID (and, when
     | enabled, their own key) in the platform UI. DRY RUN is on outside production
     | so local/test runs never hit the real API unless explicitly enabled.
     |
     */

    'arkesel' => [
        'api_key' => env('ARKESEL_API_KEY', ''),
        'sender_id' => env('ARKESEL_SENDER_ID', env('SMS_SENDER_ID', 'TicketLab')),
        'base_url' => rtrim((string) env('ARKESEL_BASE_URL', 'https://sms.arkesel.com/api/v2'), '/'),
        'sandbox' => (bool) env('ARKESEL_SANDBOX', false),
        'dry_run' => (bool) env('ARKESEL_DRY_RUN', env('APP_ENV', 'production') !== 'production'),
        'timeout' => (int) env('ARKESEL_TIMEOUT', 10),
        'rate_per_minute' => (int) env('ARKESEL_RATE_PER_MINUTE', 60),
        'chunk_size' => max(1, min(1000, (int) env('ARKESEL_CHUNK_SIZE', 100))),
        'max_recipients_per_request' => max(1, min(10000, (int) env('ARKESEL_MAX_RECIPIENTS_PER_REQUEST', 100))),
        'daily_limit' => max(0, (int) env('ARKESEL_DAILY_LIMIT', 500)),
        'callback_url' => env('ARKESEL_CALLBACK_URL'),
        'webhook_secret' => env('ARKESEL_WEBHOOK_SECRET', ''),
    ],

    /*
     |--------------------------------------------------------------------------
     | Driver Configurations
     |--------------------------------------------------------------------------
     */

    'drivers' => [
        'null' => [],

        'log' => [
            'channel' => env('SMS_LOG_CHANNEL', 'single'),
        ],

        'arkesel' => [
            'api_key' => env('ARKESEL_API_KEY', ''),
            'sender_id' => env('ARKESEL_SENDER_ID', env('SMS_SENDER_ID', 'TicketLab')),
            'endpoint' => rtrim((string) env('ARKESEL_BASE_URL', 'https://sms.arkesel.com/api/v2'), '/'),
        ],

        'mnotify' => [
            'api_key' => env('MNOTIFY_API_KEY', ''),
            'endpoint' => env('MNOTIFY_ENDPOINT', 'https://api.mnotify.com/api/sms/quick'),
        ],

        'twilio' => [
            'sid' => env('TWILIO_SID', ''),
            'token' => env('TWILIO_AUTH_TOKEN', ''),
            'from' => env('TWILIO_FROM', ''),
        ],
    ],
];
