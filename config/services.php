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

    /*
    | FCM HTTP v1 (Firebase Cloud Messaging)
    |
    | FCM_PROJECT_ID : ID du projet Firebase (Console → Paramètres du projet).
    | FCM_CREDENTIALS  : chemin absolu ou relatif à la racine du projet vers le fichier
    |                    JSON du compte de service téléchargé depuis Firebase Console
    |                    (ex. storage/app/firebase-service-account.json).
    | Ne jamais commiter ce fichier ni mettre son contenu dans le code.
    |
    | En production : définir FCM_PROJECT_ID et FCM_CREDENTIALS dans .env, puis
    | php artisan config:clear && php artisan optimize:clear
    */
    'fcm' => [
        'project_id' => filled(env('FCM_PROJECT_ID')) ? trim((string) env('FCM_PROJECT_ID')) : null,
        'credentials' => filled(env('FCM_CREDENTIALS')) ? trim((string) env('FCM_CREDENTIALS')) : null,
    ],

];
