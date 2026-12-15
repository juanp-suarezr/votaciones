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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'central_data' => [
        'url' => env('CENTRAL_DATA_URL'),
        'slug' => env('CENTRAL_DATA_SLUG'),
        'secret' => env('CENTRAL_DATA_SECRET'),
        'project' => env('CENTRAL_DATA_PROJECT', 'votaciones'),
    ],

    'green_pp' => [
        'base_url' => env('GREEN_PP_BASE_URL', 'http://localhost/api/v1/pp'),
        'token' => env('GREEN_PP_TOKEN', '1|hrpLFod7R2ppecAdGgN9d1LntnAn9PMDjRycMR2353377cdd'),
        'webhook_secret' => env('GREEN_PP_WEBHOOK_SECRET', 'secret_pp_2026'),
        'timeout' => env('GREEN_PP_TIMEOUT', 15),
        'dias_espera_envio' => (int) env('GREEN_PP_DIAS_ESPERA_ENVIO', 5),
    ],

];
