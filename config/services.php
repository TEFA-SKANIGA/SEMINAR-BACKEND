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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'rfid' => [
        'external_validation' => filter_var(env('RFID_EXTERNAL_VALIDATION', false), FILTER_VALIDATE_BOOLEAN),
        'validation_url' => env('RFID_EXTERNAL_VALIDATION_URL', 'https://mischool.mijurnal.com/api/rfid-check'),
        'timeout' => (int) env('RFID_EXTERNAL_VALIDATION_TIMEOUT', 10),
    ],

];
