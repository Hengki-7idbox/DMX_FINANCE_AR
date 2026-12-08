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

    'baserow' => [
        'url' => env('BASEROW_URL'),
        'token' => env('BASEROW_TOKEN'),
        'database_id' => env('BASEROW_DATABASE_ID'),
        'table_id' => env('BASEROW_TABLE_ID', '632'),
        'date_filter_field' => env('BASEROW_DATE_FIELD', 'Tanggal'),
    ],

    /*
    | Respons mentah Accurate (objek dokumen utuh) bisa puluhan KB per
    | transaksi. Default tidak disimpan agar tabel tidak membengkak;
    | aktifkan sementara lewat env bila sedang menelusuri masalah API.
    */
    'accurate' => [
        'store_raw_response' => env('ACCURATE_STORE_RAW_RESPONSE', false),
        'max_raw_bytes' => (int) env('ACCURATE_MAX_RAW_BYTES', 16384),
    ],

];
