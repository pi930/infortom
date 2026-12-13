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
 'stripe' => [
    'secret' => env('STRIPE_SECRET'),
    'key' => env('STRIPE_KEY'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
],

 'qonto' => [
    'api_login' => env('QONTO_API_LOGIN'),
    'api_secret' => env('QONTO_API_SECRET'),
    'client_id' => env('QONTO_CLIENT_ID'),
    'client_secret' => env('QONTO_CLIENT_SECRET'),
    'redirect_uri' => env('QONTO_REDIRECT_URI'),
    'scopes' => env('QONTO_SCOPES', 'offline_access client.read client.write client_invoice.write client_invoices.read'),
    'api_base_url' => env('QONTO_API_BASE_URL', 'https://thirdparty.qonto.com'),
    'oauth_base_url' => env('QONTO_OAUTH_BASE_URL', 'https://oauth.qonto.com'),
    'staging_token' => env('QONTO_STAGING_TOKEN'),
    'invoice_iban' => env('QONTO_INVOICE_IBAN'),
 ],
'admin' => [
    'email' => env('ADMIN_EMAIL'),
    'initial_password' => env('ADMIN_INITIAL_PASSWORD'),
    'phone' => env('ADMIN_PHONE'),
    'reset_password' => env('ADMIN_RESET_PASSWORD', false),
],


];
