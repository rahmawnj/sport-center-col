<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'mqtt' => [
        'topic' => env('MQTT_TOPIC', 'sportcenter/command'),
    ],

    'midtrans' => [
        'server_keys' => [
            '1' => env('MIDTRANS_SERVER_KEY_P', env('MIDTRANS_SERVER_KEY_1')),
            '2' => env('MIDTRANS_SERVER_KEY_SB', env('MIDTRANS_SERVER_KEY_2')),
        ],
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
