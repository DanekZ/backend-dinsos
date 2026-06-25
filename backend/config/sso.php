<?php

$issuer = rtrim(env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/');

return [
    'issuer' => $issuer,

    'client_id' => env('SSO_CLIENT_ID'),
    'client_secret' => env('SSO_CLIENT_SECRET'),
    'redirect_uri' => env('SSO_REDIRECT_URI'),
    'post_logout_redirect_uri' => env('SSO_POST_LOGOUT_REDIRECT_URI', env('APP_URL') . '/auth/logged-out'),

    // Per the deployed SSO discovery document (source of truth).
    'endpoints' => [
        'authorize' => env('SSO_AUTHORIZE_ENDPOINT', $issuer . '/authorize'),
        'token' => env('SSO_TOKEN_ENDPOINT', $issuer . '/token'),
        'userinfo' => env('SSO_USERINFO_ENDPOINT', $issuer . '/userinfo'),
        'jwks' => env('SSO_JWKS_URI', $issuer . '/.well-known/jwks.json'),
        'logout' => env('SSO_LOGOUT_ENDPOINT', $issuer . '/connect/logout'),
    ],

    // The SSO is identity-only. New SSO users get this DinSos role by default.
    // Staff roles (admin/operator/viewer) are NEVER assigned from the SSO.
    'default_new_user_role' => env('SSO_DEFAULT_NEW_USER_ROLE', 'penerima'),

    // JWKS cache TTL in seconds.
    'jwks_cache_ttl' => (int) env('SSO_JWKS_CACHE_TTL', 600),

    // Expected signing key id and algorithm from the deployed JWKS.
    'signing_alg' => env('SSO_SIGNING_ALG', 'ES256'),
    'signing_kid' => env('SSO_SIGNING_KID', 'sso-main-key'),
];
