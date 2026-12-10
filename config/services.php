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

    'zernio' => [
        'api_key' => env('ZERNIO_API_KEY'),
        'webhook_secret' => env('ZERNIO_WEBHOOK_SECRET'),
        // Durante la rotación: el secret anterior sigue válido hasta que Zernio envíe con el nuevo.
        'webhook_secret_previous' => env('ZERNIO_WEBHOOK_SECRET_PREVIOUS'),
        'webhook_max_bytes' => (int) env('ZERNIO_WEBHOOK_MAX_BYTES', 1048576),
        // Ignora eventos más viejos que N minutos (anti-replay). 0 = apagado.
        'webhook_max_age_minutes' => (int) env('ZERNIO_WEBHOOK_MAX_AGE_MINUTES', 0),
        'base_url' => env('ZERNIO_BASE_URL', 'https://zernio.com/api'),
        // Template de WhatsApp aprobado en Meta para el recordatorio de próximo servicio.
        'template_recordatorio' => env('ZERNIO_TEMPLATE_RECORDATORIO', 'recordatorio_proximo_servicio'),
        'template_language' => env('ZERNIO_TEMPLATE_LANGUAGE', 'es_MX'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
