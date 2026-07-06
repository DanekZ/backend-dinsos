<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function enableCaptchaForSecurityTest(array $overrides = []): void
{
    config()->set('dinsos.captcha', array_merge([
        'enabled' => true,
        'provider' => 'turnstile',
        'site_key' => 'captcha-site-key',
        'secret' => 'captcha-secret',
        'test_bypass_token' => 'test-captcha-token',
    ], $overrides));
}

function captchaRecipientUser(): User
{
    return User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
    ]);
}

it('rejects public recipient list without captcha token', function () {
    enableCaptchaForSecurityTest();

    $this->getJson('/api/public/penerima')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['captcha_token']);
});

it('allows public recipient list with testing bypass header', function () {
    enableCaptchaForSecurityTest();

    $this->withHeader('X-Captcha-Token', 'test-captcha-token')
        ->getJson('/api/public/penerima')
        ->assertOk();
});

it('does not accept bypass token outside testing env', function () {
    config()->set('app.env', 'local');
    enableCaptchaForSecurityTest();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->withHeader('X-Captcha-Token', 'test-captcha-token')
        ->getJson('/api/public/penerima')
        ->assertStatus(422);
});

it('accepts turnstile success without leaking token', function () {
    enableCaptchaForSecurityTest();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $response = $this->withHeader('X-Captcha-Token', 'remote-captcha-token')
        ->getJson('/api/public/penerima');

    $response->assertOk();
    expect($response->getContent())->not->toContain('remote-captcha-token');
});

it('protects recipient binding with captcha', function () {
    enableCaptchaForSecurityTest();
    Sanctum::actingAs(captchaRecipientUser(), ['penerima']);

    $this->postJson('/api/auth/recipient/bind', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['captcha_token']);
});
