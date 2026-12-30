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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'azure' => [
        'tenant_id' => env('AZURE_TENANT_ID'),
        'client_id' => env('AZURE_CLIENT_ID'),
        'client_secret' => env('AZURE_CLIENT_SECRET'),
        'graph_scope' => 'https://graph.microsoft.com/.default',
        // Windows/PHP local: ruta a cacert.pem (curl error 60). Ver storage/app/private/cacert.pem o php.ini curl.cainfo
        'ca_bundle' => env('CURL_CA_BUNDLE'),
    ],

    'contacto_mail' => [
        'from_mailbox' => env('CONTACT_MAIL_FROM', 'noreply@artecoin.es'),
        // Fallback sin .env = producción (hola@). En pruebas locales define CONTACT_MAIL_TO en `.env`.
        'to' => env('CONTACT_MAIL_TO', 'hola@artecoin.es'),
    ],

    'contacto_smtp' => [
        'host' => env('CONTACT_SMTP_HOST', 'smtp.office365.com'),
        'port' => (int) env('CONTACT_SMTP_PORT', 587),
        'encryption' => env('CONTACT_SMTP_ENCRYPTION', 'tls'),
        'username' => env('CONTACT_SMTP_USERNAME'),
        'password' => env('CONTACT_SMTP_PASSWORD'),
    ],

];
