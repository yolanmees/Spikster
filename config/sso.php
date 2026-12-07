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

    /*
    |--------------------------------------------------------------------------
    | SAML service provider
    |--------------------------------------------------------------------------
    |
    | One SAML identity provider is configured through the environment. The
    | login button only appears when all required values are set. Certificates
    | may use \n for line breaks so they fit on one environment line.
    |
    */

    'saml' => [
        'enabled' => env('SSO_SAML_ENABLED', false),
        'label' => env('SSO_SAML_LABEL', 'SAML single sign on'),
        'idp_entity_id' => env('SSO_SAML_IDP_ENTITY_ID'),
        'idp_sso_url' => env('SSO_SAML_IDP_SSO_URL'),
        'idp_certificate' => env('SSO_SAML_IDP_CERTIFICATE'),
        'sp_entity_id' => env('SSO_SAML_SP_ENTITY_ID'),
        'acs_url' => env('SSO_SAML_ACS_URL'),
        'email_attribute' => env('SSO_SAML_EMAIL_ATTRIBUTE'),
        'name_attribute' => env('SSO_SAML_NAME_ATTRIBUTE'),
        'want_assertions_signed' => env('SSO_SAML_WANT_ASSERTIONS_SIGNED', true),
        'want_messages_signed' => env('SSO_SAML_WANT_MESSAGES_SIGNED', false),
    ],

];
