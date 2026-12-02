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

    // Connexion unique (auth/realms/tahiry-realm.json)
    'keycloak' => [
        'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8180'),
        'realms' => env('KEYCLOAK_REALM', 'tahiry'),
        'client_id' => env('KEYCLOAK_CLIENT_ID', 'portail'),
        'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
        'redirect' => env('KEYCLOAK_REDIRECT_URI'),
        // Compte technique (client credentials) pour l'API d'administration : invitations, synchronisation
        'admin_client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID', 'portail-admin'),
        'admin_client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
        // Durée de validité du lien d'invitation (secondes) : 72 h (F-21)
        'duree_invitation' => 72 * 3600,
    ],

    // SMS (F-21 invitation, F-31 alertes d'échéance), voir App\Sms\Expediteur
    'sms' => [
        // « journal » : aucun envoi, SMS écrits dans storage/logs/sms.log (développement). Fournisseur réel : à ajouter.
        'pilote' => env('SMS_PILOTE', 'journal'),
        // Nom d'expéditeur affiché sur le téléphone (11 caractères au plus, selon les opérateurs)
        'expediteur' => env('SMS_EXPEDITEUR', 'Tahiry'),
    ],

];
