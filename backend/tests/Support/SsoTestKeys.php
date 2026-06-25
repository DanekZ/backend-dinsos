<?php

namespace Tests\Support;

use Firebase\JWT\JWT;

/**
 * Test-only helper: generates a local EC P-256 keypair, exposes a JWKS
 * matching the deployed SSO shape (kid "sso-main-key", alg ES256, use sig),
 * and signs id_tokens. NEVER used outside tests.
 */
class SsoTestKeys
{
    public string $kid;
    public string $privatePem;
    public string $publicPem;
    /** @var array{crv:string,x:string,y:string} */
    private array $coords;

    public function __construct(string $kid = 'sso-main-key')
    {
        $this->kid = $kid;

        $res = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        if ($res === false) {
            throw new \RuntimeException('Failed to generate EC keypair: ' . openssl_error_string());
        }

        $privatePem = '';
        openssl_pkey_export($res, $privatePem);
        $this->privatePem = $privatePem;
        $details = openssl_pkey_get_details($res);
        $this->publicPem = $details['key'];

        $this->coords = [
            'crv' => 'P-256',
            'x' => $this->base64url($details['ec']['x']),
            'y' => $this->base64url($details['ec']['y']),
        ];
    }

    /** The public JWKS document, as the SSO's jwks_uri would return it. */
    public function jwks(): array
    {
        return [
            'keys' => [[
                'kty' => 'EC',
                'use' => 'sig',
                'alg' => 'ES256',
                'kid' => $this->kid,
                'crv' => $this->coords['crv'],
                'x' => $this->coords['x'],
                'y' => $this->coords['y'],
            ]],
        ];
    }

    /**
     * Sign an id_token with these claims (ES256, kid header set).
     * @param array<string,mixed> $claims
     */
    public function signIdToken(array $claims): string
    {
        return JWT::encode($claims, $this->privatePem, 'ES256', $this->kid);
    }

    /**
     * Build a valid set of default claims for the configured issuer/client.
     * @param array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    public function defaultClaims(array $overrides = []): array
    {
        $now = time();

        return array_merge([
            'iss' => config('sso.issuer'),
            'aud' => config('sso.client_id'),
            'sub' => 'sso-user-123',
            'email' => 'warga@example.test',
            'name' => 'Warga Uji',
            'nonce' => 'nonce-abc',
            'iat' => $now,
            'exp' => $now + 300,
        ], $overrides);
    }

    private function base64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
