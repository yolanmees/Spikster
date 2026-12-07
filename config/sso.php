<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Single sign on
    |--------------------------------------------------------------------------
    |
    | One generic OpenID Connect provider is configured through the environment.
    | The button on the login page only appears when all required values are set.
    |
    */

    'enabled' => env('SSO_ENABLED', false),

    'default_role' => env('SSO_DEFAULT_ROLE', 'Customer'),

    'providers' => [
        'oidc' => [
            'label' => env('SSO_OIDC_LABEL', 'Single sign on'),
            'authorize_url' => env('SSO_OIDC_AUTHORIZE_URL'),
            'token_url' => env('SSO_OIDC_TOKEN_URL'),
            'jwks_url' => env('SSO_OIDC_JWKS_URL'),
            'id_token_alg' => env('SSO_OIDC_ID_TOKEN_ALG', 'RS256'),
            'kid' => env('SSO_OIDC_KID'),
            'issuer' => env('SSO_OIDC_ISSUER'),
            'client_id' => env('SSO_OIDC_CLIENT_ID'),
            'client_secret' => env('SSO_OIDC_CLIENT_SECRET'),
            'redirect_uri' => env('SSO_OIDC_REDIRECT_URI'),
        ],
    ],

];
