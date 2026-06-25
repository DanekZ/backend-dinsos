<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\SsoTestKeys;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
    config()->set('sso.default_new_user_role', 'penerima');

    // Deterministic SPA landing URL for the redirect assertion.
    config()->set('sso.spa_callback_url', 'http://localhost:5173/auth/sso/callback');

    $this->keys = new SsoTestKeys();

    Cache::flush();
});

it('redirects a browser-style callback to the SPA with the token in the query string', function () {
    // 1. Start a real flow to obtain a server-stored state + nonce.
    [$state, $stored] = startSsoFlow($this);

    // 2. Sign a matching id_token and fake the SSO token + JWKS endpoints.
    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-browser-001',
        'email' => 'browser@example.test',
        'name' => 'Browser Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    // 3. A browser navigation: GET WITHOUT the JSON Accept header => NOT expectsJson().
    $response = $this->get('/api/auth/sso/callback?state='.$state.'&code=browser-code');

    // 4. 302 to the SPA callback URL carrying a non-empty token query param.
    $response->assertStatus(302);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('http://localhost:5173/auth/sso/callback?');

    $query = [];
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($query)->toHaveKey('token')
        ->and($query['token'])->toBeString()->not->toBeEmpty();

    // 5. Same side effects as the JSON path: the user was provisioned...
    $user = User::where('sso_sub', 'sso-browser-001')->first();
    expect($user)->not->toBeNull()
        ->and($user->role->value)->toBe('penerima');

    // 6. ...and the token in the URL is a real, working Sanctum token.
    $this->withHeader('Authorization', 'Bearer '.$query['token'])
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', 'browser@example.test');

    // 7. State is single-use even on the redirect path.
    expect(Cache::get("sso:flow:{$state}"))->toBeNull();
});

it('still returns JSON {token,user} when the callback expects JSON (Task-4 contract preserved)', function () {
    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-json-001',
        'email' => 'json@example.test',
        'name' => 'Json Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    // getJson() sends Accept: application/json => expectsJson() is true.
    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=json-code')
        ->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'sso_sub', 'name', 'email', 'role'],
        ])
        ->assertJsonPath('user.sso_sub', 'sso-json-001')
        ->assertJsonPath('user.role', 'penerima');
});
