<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SsoTestKeys;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit/Support/Pii');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit/Resources');

pest()->extend(TestCase::class)
    ->in('Unit/Enums');

pest()->extend(TestCase::class)
    ->in('Unit/Sso');

pest()->extend(TestCase::class)
    ->in('Unit/Config');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit/PinCredentialTest.php');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Fake the SSO token + JWKS endpoints.
 * $idToken is the signed JWT returned by the token endpoint;
 * JWKS exposes the matching public key.
 */
function fakeSsoEndpoints(string $idToken, SsoTestKeys $keys): void
{
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'at-opaque',
            'id_token' => $idToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], 200),
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($keys->jwks(), 200),
    ]);
}

/**
 * Hit the redirect endpoint in json mode, extract the state from authorize_url,
 * and return [state, stored_flow] for use in callback tests.
 */
function startSsoFlow($test): array
{
    $redirect = $test->getJson('/api/auth/sso/redirect?mode=json');
    $redirect->assertOk();

    $authorizeUrl = $redirect->json('authorize_url');
    expect($authorizeUrl)->toBeString()->not->toBeEmpty();

    $query = [];
    parse_str(parse_url($authorizeUrl, PHP_URL_QUERY), $query);
    $state = $query['state'];

    $stored = Cache::get("sso:flow:{$state}");
    expect($stored)->toBeArray()
        ->and($stored)->toHaveKeys(['verifier', 'nonce']);

    return [$state, $stored];
}
