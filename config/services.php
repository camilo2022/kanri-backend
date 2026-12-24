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

    'expo' => [
        'url' => 'https://exp.host/--/api/v2/push',
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'siesa' => [
        'url' => env('SIESA_URL'),
        'username' => env('SIESA_USERNAME'),
        'password' => env('SIESA_PASSWORD'),
    ],

    // Visual TNS (Firebird 2.5), por la extensión pdo_firebird
    'tns' => [
        'host' => env('TNS_HOST', 'localhost'),
        'port' => env('TNS_PORT'),
        'database' => env('TNS_DATABASE'),
        'username' => env('TNS_USERNAME', 'sysdba'),
        'password' => env('TNS_PASSWORD'),
    ],

    // Chrome con el que se imprimen los PDF. Sin ruta, ChromePdfService lo busca solo en el equipo
    'chrome' => [
        'path' => env('CHROME_PATH'),
    ],

];
