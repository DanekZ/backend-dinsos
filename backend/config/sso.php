<?php

$issuer = rtrim(env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/');

return [
    // OIDC issuer. MUST equal the `iss` claim in id_tokens.
    'issuer' => $issuer,

    // Confidential client credentials (client_secret_post auth).
    'client_id' => env('SSO_CLIENT_ID'),
    'client_secret' => env('SSO_CLIENT_SECRET'),

    // Where the SSO sends the auth code back to (this app's callback).
    'redirect_uri' => env('SSO_REDIRECT_URI', 'http://127.0.0.1:8000/api/auth/sso/callback'),

    // Where the SSO returns the user after RP-initiated logout.
    'post_logout_redirect_uri' => env('SSO_POST_LOGOUT_REDIRECT_URI', 'http://localhost:5173/'),

    // Where a BROWSER-style SSO callback lands the user back inside the SPA.
    // The minted token is appended as ?token=...; the SPA must immediately
    // consume it and strip it from the URL (see Plan 5, Task 5).
    'spa_callback_url' => env('SSO_SPA_CALLBACK_URL', 'http://localhost:5173/auth/sso/callback'),

    // Where the SSO sends back-channel logout tokens.
    'backchannel_logout_uri' => env('SSO_BACKCHANNEL_LOGOUT_URI', 'http://127.0.0.1:8000/api/auth/sso/backchannel'),

    // DinSos owns authorization. New SSO identities default to this role.
    // NEVER assign staff roles from SSO claims.
    'default_new_user_role' => env('SSO_DEFAULT_NEW_USER_ROLE', 'penerima'),

    // Endpoints from the deployed SSO discovery document. Derived from
    // the issuer; overridable per-endpoint if discovery ever diverges.
    'endpoints' => [
        'authorize' => env('SSO_AUTHORIZE_ENDPOINT', $issuer . '/authorize'),
        'token' => env('SSO_TOKEN_ENDPOINT', $issuer . '/token'),
        'userinfo' => env('SSO_USERINFO_ENDPOINT', $issuer . '/userinfo'),
        'jwks' => env('SSO_JWKS_ENDPOINT', $issuer . '/.well-known/jwks.json'),
        'logout' => env('SSO_LOGOUT_ENDPOINT', $issuer . '/connect/logout'),
    ],

    // Expected id_token signing key id and algorithm (contract).
    'jwks_kid' => env('SSO_JWKS_KID', 'sso-main-key'),
    'signing_alg' => 'ES256',

    // JWKS cache TTL in seconds.
    'jwks_cache_ttl' => (int) env('SSO_JWKS_CACHE_TTL', 600),

    'production' => [
        'staff_client_registered' => env('SSO_PROD_STAFF_CLIENT_REGISTERED', false),
        'warga_client_registered' => env('SSO_PROD_WARGA_CLIENT_REGISTERED', false),
        'api_audience' => env('SSO_API_AUDIENCE', 'TBD_SSO_API_AUDIENCE'),
        'web_origin' => env('FRONTEND_URL', 'http://localhost:5173'),
        'cors_allowed_origins' => env('SSO_CORS_ALLOWED_ORIGINS'),
        'flutter_app_link_verified' => env('SSO_FLUTTER_APP_LINK_VERIFIED', false),
        'citizen_identity_decision' => env('SSO_CITIZEN_IDENTITY_DECISION', 'TBD_CITIZEN_IDENTITY_DECISION'),
        'otp_gateway_decision' => env('SSO_OTP_GATEWAY_DECISION', 'TBD_OTP_GATEWAY_DECISION'),
        'staff_login_tested_at' => env('SSO_STAFF_LOGIN_TESTED_AT'),
        'warga_login_tested_at' => env('SSO_WARGA_LOGIN_TESTED_AT'),
        'runbook' => env('SSO_PROD_RUNBOOK', base_path('../docs/runbooks/sso-production.md')),
    ],
];
