<?php

declare(strict_types=1);

namespace App\Services\Sso;

use InvalidArgumentException;

class SsoClient
{
    /**
     * Generate an RFC 7636 high-entropy PKCE code verifier.
     * 32 random bytes -> base64url (43 chars), no padding.
     */
    public function generateCodeVerifier(): string
    {
        return $this->base64UrlEncode(random_bytes(32));
    }

    /**
     * Derive the S256 code challenge: base64url(sha256(verifier)), no padding.
     */
    public function codeChallenge(string $verifier): string
    {
        return $this->base64UrlEncode(hash('sha256', $verifier, true));
    }

    /**
     * Build the SSO authorize URL (Authorization Code + PKCE S256).
     *
     * @param  array{state:string,nonce:string,code_challenge:string,scope?:string}  $opts
     */
    public function authorizeUrl(array $opts): string
    {
        foreach (['state', 'nonce', 'code_challenge'] as $required) {
            if (! isset($opts[$required]) || $opts[$required] === '') {
                throw new InvalidArgumentException("Missing required option [{$required}] for authorizeUrl.");
            }
        }

        $params = [
            'response_type' => 'code',
            'client_id' => (string) config('sso.client_id'),
            'redirect_uri' => (string) config('sso.redirect_uri'),
            'scope' => $opts['scope'] ?? 'openid profile email',
            'state' => $opts['state'],
            'nonce' => $opts['nonce'],
            'code_challenge' => $opts['code_challenge'],
            'code_challenge_method' => 'S256',
        ];

        return rtrim((string) config('sso.endpoints.authorize'), '?')
            .'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
