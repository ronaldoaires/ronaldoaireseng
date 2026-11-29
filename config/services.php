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
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // Relative URIs are expanded to the app URL by Socialite.
        'redirect' => '/entrar/google/retorno',
    ],
    // Cloudflare Turnstile on public forms. Disabled locally and in tests by default.
    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED', ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],
    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        // Sent as the Pix payer when the buyer gave no e-mail. It must not be the
        // e-mail of the Mercado Pago account that receives the payments.
        'payer_email' => env('MERCADOPAGO_PAYER_EMAIL', 'contato@ronaldoaires.eng.br'),
    ],
    // Instagram API with Facebook Login (system user token, never expires).
    'instagram' => [
        'app_id' => env('INSTAGRAM_APP_ID'),
        'app_secret' => env('INSTAGRAM_APP_SECRET'),
        'account_id' => env('INSTAGRAM_ACCOUNT_ID'),
        'access_token' => env('INSTAGRAM_ACCESS_TOKEN'),
        'redirect_uri' => env('INSTAGRAM_REDIRECT_URI'),
        // Any random string, typed again in the Meta dashboard when the webhook is set up.
        'webhook_verify_token' => env('INSTAGRAM_WEBHOOK_VERIFY_TOKEN'),
        'graph_version' => env('INSTAGRAM_GRAPH_VERSION', 'v23.0'),
    ],
    // YouTube Data API v3 for the comment auto-replies. Separate OAuth client from
    // the Google login; the refresh token comes from the OAuth Playground with the
    // youtube.force-ssl scope and does not expire while the app is "In production".
    'youtube' => [
        'client_id' => env('YOUTUBE_CLIENT_ID'),
        'client_secret' => env('YOUTUBE_CLIENT_SECRET'),
        'refresh_token' => env('YOUTUBE_REFRESH_TOKEN'),
        // Safety cap per check: each reply costs 50 of the 10,000 daily quota units.
        'max_replies_per_check' => (int) env('YOUTUBE_MAX_REPLIES_PER_CHECK', 20),
    ],

];
