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

    'pdf_service' => [
        'base_url' => env('PDF_SERVICE_BASE_URL', 'http://negomaster.ch:8001'),
        'url'      => env('PDF_SERVICE_URL', 'http://negomaster.ch:8001/ask'),
        'timeout'  => env('PDF_SERVICE_TIMEOUT', 90),
    ],

    'google' => [
        'client_id'     => env('CLIENT_ID'),
        'client_secret' => env('CLIENT_SECRET'),
        'redirect_url'  => env('REDIRECT_URL'),
        'code'          => env('CODE'),
    ],

    'fcm' => [
        'server_key' => env('FCM_SERVER_KEY'),
    ],

    'apple_iap' => [
        'live_url'    => env('LIVE_IN_APP_PURCHASE_VERIFY_RECEIPT_URL', 'https://buy.itunes.apple.com/verifyReceipt'),
        'sandbox_url' => env('SANDBOX_IN_APP_PURCHASE_VERIFY_RECEIPT_URL', env('SANBOX_IN_APP_PURCHASE_VERIFY_RECEIPT_URL', 'https://sandbox.itunes.apple.com/verifyReceipt')),
        'password'    => env('IN_APP_PURCHASE_PASSWORD'),
    ],

    'google_play' => [
        'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME'),
        'sub_url'      => env('SUB_URL'),
        'product_url'  => env('PRODUCT_URL'),
    ],

];
