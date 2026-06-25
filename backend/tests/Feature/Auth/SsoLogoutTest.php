<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('revokes the current Sanctum token and returns the SSO logout url', function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.endpoints.logout', 'https://api-sso.timeh.my.id/connect/logout');
    config()->set('sso.post_logout_redirect_uri', 'http://localhost/auth/logged-out');

    $user = User::factory()->create([
        'sso_sub' => 'sso-sub-abc',
        'role'    => 'penerima',
        'aktif'   => true,
    ]);

    $plain = $user->createToken('web', ['penerima'])->plainTextToken;

    $resp = $this->withHeader('Authorization', "Bearer {$plain}")
        ->postJson('/api/auth/sso/logout');

    $resp->assertOk()
        ->assertJsonStructure(['message', 'sso_logout_url']);

    $url = $resp->json('sso_logout_url');
    expect($url)->toStartWith('https://api-sso.timeh.my.id/connect/logout');
    expect($url)->toContain('post_logout_redirect_uri=' . rawurlencode('http://localhost/auth/logged-out'));
    expect($url)->toContain('client_id=dinsos-client');

    // Token is revoked: subsequent authed request is 401.
    $this->withHeader('Authorization', "Bearer {$plain}")
        ->getJson('/api/penerima/cek-status')
        ->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

it('includes id_token_hint when the client supplies it', function () {
    config()->set('sso.endpoints.logout', 'https://api-sso.timeh.my.id/connect/logout');
    config()->set('sso.post_logout_redirect_uri', 'http://localhost/auth/logged-out');

    $user = User::factory()->create(['sso_sub' => 's1', 'role' => 'penerima', 'aktif' => true]);
    $plain = $user->createToken('web', ['penerima'])->plainTextToken;

    $resp = $this->withHeader('Authorization', "Bearer {$plain}")
        ->postJson('/api/auth/sso/logout', ['id_token_hint' => 'the-id-token']);

    $resp->assertOk();
    expect($resp->json('sso_logout_url'))->toContain('id_token_hint=the-id-token');
});

it('requires authentication', function () {
    $this->postJson('/api/auth/sso/logout')->assertUnauthorized();
});
