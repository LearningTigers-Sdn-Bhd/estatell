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

    // Google Tag Manager on the public pages only. Leave it empty outside production so demo and local visits are not counted.
    'google_tag_manager' => [
        'container_id' => env('GTM_CONTAINER_ID'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'ttlock' => [
        'base_url' => env('TTLOCK_BASE_URL', 'https://euapi.ttlock.com'),
        'client_id' => env('TTLOCK_CLIENT_ID'),
        'client_secret' => env('TTLOCK_CLIENT_SECRET'),
    ],

    'curlec' => [
        'base_url' => env('CURLEC_BASE_URL', 'https://api.razorpay.com/v1'),
        'account' => env('CURLEC_ACCOUNT', 'primary'),
        'key_id' => env('CURLEC_KEY_ID'),
        'key_secret' => env('CURLEC_KEY_SECRET'),
        'webhook_secret' => env('CURLEC_WEBHOOK_SECRET'),
        // The test keys a booking website in Test payment mode uses. See docs/29-booking-engine/04-payment.md#payment-mode.
        'test' => [
            'key_id' => env('CURLEC_TEST_KEY_ID'),
            'key_secret' => env('CURLEC_TEST_KEY_SECRET'),
            'webhook_secret' => env('CURLEC_TEST_WEBHOOK_SECRET'),
        ],
        // Curlec's charge per normal refund, which the property pays. See docs/30-commission-fees/03-ledger.md#refund-cost.
        'refund_fee' => env('CURLEC_REFUND_FEE', '0.50'),
    ],

    'channex' => [
        'base_url' => env('CHANNEX_BASE_URL', 'https://staging.channex.io/api/v1'),
        'api_key' => env('CHANNEX_API_KEY'),
        'group_id' => env('CHANNEX_GROUP_ID'),
        'webhook_secret' => env('CHANNEX_WEBHOOK_SECRET'),
    ],

    // Road distances to nearby places. Without a key, pages show the direct distance. See docs/29-booking-engine/06-content-registries.md#road-distance.
    'geoapify' => [
        'base_url' => env('GEOAPIFY_BASE_URL', 'https://api.geoapify.com/v1'),
        'api_key' => env('GEOAPIFY_API_KEY'),
    ],

    'bukku' => [
        'base_url' => env('BUKKU_BASE_URL', 'https://api.bukku.my'),
        'staging_url' => env('BUKKU_STAGING_URL', 'https://api.staging.bukku.dev'),
    ],

    'qne' => [
        'base_url' => env('QNE_BASE_URL', 'https://openapi.account.qne.cloud'),
    ],

    'malaysia_holiday' => [
        'base_url' => env('MALAYSIA_HOLIDAY_BASE_URL', 'https://malaysia-holiday.dydxsoft.my/api/v1'),
    ],

    'millionsend' => [
        'base_url' => env('MILLIONSEND_BASE_URL'),
        'api_key' => env('MILLIONSEND_API_KEY'),
        'webhook_secret' => env('MILLIONSEND_WEBHOOK_SECRET'),
        'guests_webhook_secret' => env('MILLIONSEND_GUESTS_WEBHOOK_SECRET'),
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

];
