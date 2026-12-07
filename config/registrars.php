<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domain registrars
    |--------------------------------------------------------------------------
    |
    | Each provider owns one driver. Add more providers here to offer a choice
    | in the panel and the API. Credentials stay in the environment file.
    |
    */

    'default' => env('REGISTRAR_DEFAULT', 'transip'),

    'providers' => [
        'transip' => [
            'driver' => 'transip',
            'login' => env('TRANSIP_LOGIN'),
            'private_key' => env('TRANSIP_PRIVATE_KEY'),
            'base_url' => env('TRANSIP_API_URL', 'https://api.transip.nl/v6'),
        ],
    ],

];
