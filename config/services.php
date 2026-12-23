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

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'proxy_url' => env('TELEGRAM_PROXY_URL'),
        'alert_chat_ids' => env('TELEGRAM_ALERT_CHAT_IDS'),
        'error_cache_store' => env('TELEGRAM_ERROR_CACHE_STORE', 'file'),
    ],

    'daily_brief' => [
        'token' => env('DAILY_BRIEF_MONITORING_TOKEN'),
    ],

    'yookassa' => [
        'shop_id' => env('YOOKASSA_SHOP_ID'),
        'receipt_shop_id' => env('YOOKASSA_RECEIPT_SHOP_ID'),
        'secret_key' => env('YOOKASSA_SECRET_KEY'),
    ],

    'yandex_seo' => [
        'token' => env('YANDEX_SEO_TOKEN'),
        'token_file' => env('YANDEX_SEO_TOKEN_FILE'),
    ],

    'yandex_metrika' => [
        'counter_id' => (int) env('YANDEX_METRIKA_COUNTER_ID', 112719345),
    ],

];
