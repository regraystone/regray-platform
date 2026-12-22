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
     * Sign in with Google (Socialite). The OAuth client in Google Cloud must
     * list the redirect below as an authorised redirect URI. Without a client
     * id and secret the Google buttons are hidden.
     */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/auth/google/callback'),
    ],

    /*
     * Maps. A public token (pk.…), safe to send to the browser; limit it to
     * the site's URLs in the Mapbox account.
     */
    'mapbox' => [
        'public_token' => env('MAPBOX_PUBLIC_TOKEN'),
    ],

    /*
     * Online payments. Without a secret key clients cannot pay online, and
     * without the webhook secret nothing that PayMongo sends is let in. Make
     * the webhook with "php artisan paymongo:webhook".
     */
    'paymongo' => [
        'url' => env('PAYMONGO_URL', 'https://api.paymongo.com'),
        'secret_key' => env('PAYMONGO_SECRET_KEY'),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
