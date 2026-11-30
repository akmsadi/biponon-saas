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

    /*
     * Off-site copy of each nightly backup. The refresh token never expires; the job swaps it for a
     * short-lived access token before every upload. Leave any of the three empty to skip uploading.
     */
    'dropbox' => [
        'client_id' => env('DROPBOX_CLIENT_ID'),
        'client_secret' => env('DROPBOX_CLIENT_SECRET'),
        'refresh_token' => env('DROPBOX_REFRESH_TOKEN'),
        'backup_folder' => env('DROPBOX_BACKUP_FOLDER', '/saas_database'),
        // How many backup zips to keep in the folder; older ones are deleted after each upload. 0 keeps all.
        'keep_backups' => (int) env('DROPBOX_KEEP_BACKUPS', 7),
    ],

    /*
     * Monthly payments for self-registered organizations go through Stripe Checkout. The webhook secret
     * (whsec_…) comes from the webhook endpoint set up in the Stripe dashboard. The product (prod_…) names
     * the charge on Stripe's receipts and reports; without one, Checkout names it "{app name} — one month".
     */
    'stripe' => [
        'secret' => env('STRIPE_API_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'monthly_product' => env('STRIPE_REGULAR_PRODUCT'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
