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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'bodacc' => [
        'key' => env('BODACC_API_KEY'),
        'max_records_per_scan' => env('BODACC_MAX_RECORDS', 10000),
    ],

    'pappers' => [
        'api_key' => env('PAPPERS_API_KEY'),
    ],

    'inpi' => [
        'username' => env('INPI_USERNAME'),
        'password' => env('INPI_PASSWORD'),
        'proxy'    => env('INPI_PROXY'),
    ],

    'dila' => [
        'client_id'     => env('DILA_CLIENT_ID'),
        'client_secret' => env('DILA_CLIENT_SECRET'),
        'oauth_url'     => env('DILA_OAUTH_URL', 'https://oauth.piste.gouv.fr/api/oauth/token'),
        'base_url'      => env('DILA_BASE_URL', 'https://api.piste.gouv.fr/dila/legifrance/lf-engine-app'),
    ],

    'infogreffe' => [
        'api_key' => env('INFOGREFFE_API_KEY'),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    'ma_news' => [
        'disable_ssl_verify' => env('MA_NEWS_DISABLE_SSL_VERIFY', false),
    ],

    'ntfy' => [
        // Notifications push (récap crons). URL = serveur public ntfy.sh ou instance auto-hébergée.
        // Sans NTFY_TOPIC défini : aucune notification n'est envoyée (no-op).
        'url'   => env('NTFY_URL', 'https://ntfy.sh'),
        'topic' => env('NTFY_TOPIC'),
    ],

];
