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

    // Connexion unique (client Keycloak « app-recouvrement »)
    'keycloak' => [
        'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8180'),
        'realms' => env('KEYCLOAK_REALM', 'tahiry'),
        'client_id' => env('KEYCLOAK_CLIENT_ID', 'app-recouvrement'),
        'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
        'redirect' => env('KEYCLOAK_REDIRECT_URI'),
    ],

    // Portail Tahiry : vérification des droits et sélecteur d'applications
    'portail' => [
        'url' => rtrim((string) env('PORTAIL_URL', 'http://localhost:8100'), '/'),
        // Code de cet outil dans le catalogue du portail
        'code_outil' => 'recouvrement',
        // Secret de vérification des webhooks reçus du portail (HMAC-SHA256)
        'secret_webhook' => env('TAHIRY_WEBHOOK_SECRET'),
        // Délai maximal entre l'émission d'un webhook et sa réception (protection contre le rejeu)
        'tolerance_webhook' => 300,
    ],

];
